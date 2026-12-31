<?php

namespace App\Services\BulkImport\Definitions;

use App\Services\BulkImport\Concerns\NormalizesImportValues;
use App\Services\BulkImport\Definitions\Concerns\ResolvesImportReferences;
use App\Services\BulkImport\EntityDefinition;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\PeriodLock;

class JournalEntryDefinition implements EntityDefinition
{
    use NormalizesImportValues;
    use ResolvesImportReferences;

    public function key(): string { return 'journal-entries'; }
    public function permission(): string { return 'import-journal-entries'; }
    public function createPermission(): string { return 'create-journal-entries'; }
    public function headers(): array { return ['journal_number', 'journal_date', 'reference', 'description', 'debit_account', 'credit_account', 'amount', 'line_description', 'status', 'project_code']; }
    public function requiredFields(): array { return ['journal_number', 'journal_date', 'description', 'debit_account', 'credit_account', 'amount']; }
    public function aliases(): array { return ['journal_number' => ['journal no', 'transaction_id', 'entity_number'], 'journal_date' => ['date'], 'reference' => ['reference_number'], 'debit_account' => ['debit chart account'], 'credit_account' => ['credit chart account'], 'amount' => ['debit', 'credit', 'net_amount']]; }
    public function example(): array { return ['JE-ZOHO-1001', date('Y-m-d'), 'BJV004', 'Imported manual journal from Zoho Books', '1020101', '5300', '423', 'Cash in hand adjustment', 'posted', '']; }
    public function instructions(): array { return ['journal_number is the duplicate key.', 'Each row creates one balanced journal with one debit account and one credit account.', 'Debit and credit accounts must already exist in Chart Of Accounts.', 'project_code is optional. It goes on the debit line when that is an income or expense account, otherwise on the credit line; a row where neither can carry a project is refused. Updating a journal keeps its project only when the same code is given; a blank code clears it.']; }
    public function prepare(array $row): array { $row['journal_number'] = $this->text($row['journal_number'] ?? ''); $row['status'] = strtolower($this->text($row['status'] ?? 'posted')) ?: 'posted'; return $row; }
    public function identity(array $row): string { return strtolower($this->text($row['journal_number'] ?? '')); }

    public function validate(array $row, int $tenantId): array
    {
        $errors = [];
        foreach ($this->requiredFields() as $field) if ($this->text($row[$field] ?? '') === '') $errors[] = ucfirst(str_replace('_', ' ', $field)).' is required.';
        if (!$this->dateValue($row['journal_date'] ?? null)) $errors[] = 'Journal date is invalid.';
        $debit = $this->chartAccount($row['debit_account'] ?? null, $tenantId);
        $credit = $this->chartAccount($row['credit_account'] ?? null, $tenantId);
        if (!$debit) $errors[] = 'Debit account was not found.';
        if (!$credit) $errors[] = 'Credit account was not found.';
        if ($debit && $credit && $debit->id === $credit->id) $errors[] = 'Debit and credit accounts must be different.';
        if ($this->decimal($row['amount'] ?? 0) <= 0) $errors[] = 'Amount must be greater than zero.';
        if (!in_array($row['status'], ['draft', 'posted'], true)) $errors[] = 'Status is invalid.';
        // Stage C3: only a user who can approve journals may import posted journals. import() checks again with the actor.
        if ($row['status'] === 'posted' && auth()->user() && \Workdo\Account\Services\JournalApproval::needsApproval(auth()->user())) $errors[] = 'You cannot approve journals: import them as draft for an approver to approve and post.';
        if (($code = $this->text($row['project_code'] ?? '')) !== '') {
            $project = $this->project($code, $tenantId);
            if (!$project) {
                $errors[] = 'Project code was not found.';
            } else {
                if ($debit && $credit && !\Workdo\Account\Services\CostCentres::carries($debit) && !\Workdo\Account\Services\CostCentres::carries($credit)) {
                    $errors[] = 'A project can only be set on an income or expense account, and neither account is one.';
                }
                if (!$project->isActive() && !$this->journalHasProject($row, $tenantId, (int) $project->id)) {
                    $errors[] = 'Project '.$project->code.' is closed.';
                }
            }
        }
        return $errors;
    }

    /** C1b (#63): finance project of this company by code (case ignored); never another company's. */
    private function project(string $code, int $tenantId): ?\Workdo\Account\Models\FinanceProject
    {
        return \Workdo\Account\Models\FinanceProject::where('created_by', $tenantId)->whereRaw('LOWER(code) = ?', [mb_strtolower($code)])->first();
    }

    /** An existing journal of this number already carries the project, so a closed project may stay on it. */
    private function journalHasProject(array $row, int $tenantId, int $projectId): bool
    {
        $journal = JournalEntry::where('created_by', $tenantId)->where('entry_type', 'manual')->whereRaw('LOWER(journal_number) = ?', [$this->identity($row)])->first();

        return $journal !== null && $journal->items()->where('project_id', $projectId)->exists();
    }

    public function duplicate(array $row, int $tenantId): bool
    {
        return JournalEntry::where('created_by', $tenantId)->where('entry_type', 'manual')->whereRaw('LOWER(journal_number) = ?', [$this->identity($row)])->exists();
    }

    public function import(array $row, string $strategy, int $tenantId, int $actorId): string
    {
        $journal = JournalEntry::where('created_by', $tenantId)->where('entry_type', 'manual')->whereRaw('LOWER(journal_number) = ?', [$this->identity($row)])->first();
        if ($journal && $strategy === 'skip') return 'skipped';

        $amount = round($this->decimal($row['amount']), 2);
        $debitAccount = $this->chartAccount($row['debit_account'] ?? null, $tenantId);
        $creditAccount = $this->chartAccount($row['credit_account'] ?? null, $tenantId);
        $header = [
            'journal_number' => $this->text($row['journal_number']),
            'journal_date' => $this->dateValue($row['journal_date']),
            'entry_type' => 'manual',
            'reference_type' => $this->nullableText($row['reference'] ?? null) ?: 'Manual Journal',
            'reference_id' => null,
            'description' => $this->text($row['description']),
            'total_debit' => $amount,
            'total_credit' => $amount,
            'status' => $row['status'],
        ];
        $lineDescription = $this->nullableText($row['line_description'] ?? null) ?: $this->text($row['description']);
        // C1b (#63): the project goes on the debit line if it can carry one, otherwise on the credit line (validate() refused rows where neither can).
        $projectCode = $this->text($row['project_code'] ?? '');
        $projectId = $projectCode !== '' ? (int) $this->project($projectCode, $tenantId)?->id : null;
        $debitProject = $projectId && \Workdo\Account\Services\CostCentres::carries($debitAccount) ? $projectId : null;
        $creditProject = $projectId && !$debitProject && \Workdo\Account\Services\CostCentres::carries($creditAccount) ? $projectId : null;
        if ($projectId && !$debitProject && !$creditProject) {
            throw new \RuntimeException('A project can only be set on an income or expense account, and neither account is one.');
        }

        return DB::transaction(function () use ($journal, $header, $strategy, $tenantId, $actorId, $debitAccount, $creditAccount, $amount, $lineDescription, $debitProject, $creditProject) {
            // Codex review: recheck at write time with the importing user, who may have lost the permission since the file was checked.
            $selfApproved = false;
            if ($header['status'] === 'posted' && \Workdo\Account\Services\JournalApproval::active()) {
                if (\Workdo\Account\Services\JournalApproval::needsApproval(\App\Models\User::find($actorId))) {
                    throw new \RuntimeException('You cannot approve journals: import them as draft for an approver to approve and post.');
                }
                $selfApproved = true;
            }
            if ($journal) {
                $journal = JournalEntry::where('created_by', $tenantId)->lockForUpdate()->findOrFail($journal->id);
                // A closed month is refused first, with its own message.
                app(PeriodLock::class)->checkLinesOf([$journal->id]);
                if (!$journal->isDraft()) {
                    throw new \RuntimeException('Journal '.$journal->journal_number.' is '.$journal->status.' and cannot be changed by import. Reverse it and import a new journal instead.');
                }
                // A changed draft needs a fresh approval; the importer is now its last editor.
                $journal->forceFill(['approved_by' => $selfApproved ? $actorId : null, 'approved_at' => $selfApproved ? now() : null, 'last_edited_by' => $actorId])->fill($header)->save();
                $journal->items()->delete();
                $result = 'updated';
            } else {
                $journal = JournalEntry::create($header + ['creator_id' => $actorId, 'created_by' => $tenantId]);
                if ($selfApproved) {
                    $journal->forceFill(['approved_by' => $actorId, 'approved_at' => now()])->save();
                }
                $result = 'imported';
            }

            $journal->items()->createMany([
                ['account_id' => $debitAccount->id, 'description' => $lineDescription, 'debit_amount' => $amount, 'credit_amount' => 0, 'project_id' => $debitProject, 'creator_id' => $actorId, 'created_by' => $tenantId],
                ['account_id' => $creditAccount->id, 'description' => $lineDescription, 'debit_amount' => 0, 'credit_amount' => $amount, 'project_id' => $creditProject, 'creator_id' => $actorId, 'created_by' => $tenantId],
            ]);

            return $result;
        });
    }
}
