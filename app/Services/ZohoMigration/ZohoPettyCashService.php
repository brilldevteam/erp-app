<?php

namespace App\Services\ZohoMigration;

use App\Models\User;
use App\Models\ZohoMigrationBatch;
use App\Models\ZohoMigrationEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Services\JournalService;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/**
 * The migration's Petty cash step: shows the petty cash account's ledger history in the Petty Cash menu.
 *
 * The earlier steps (vendor payments, expenses, bank transfers, manual journals) already posted every petty cash
 * movement to the ledger. This step only reads the posted lines of the chosen petty cash account: each money-in
 * line becomes a petty cash fund (top-up) and each money-out line an approved request with its expense, in the
 * category the client set for the account it was spent on. Records are saved directly, without the events that
 * post journals, so the accounts do not change; the import is refused unless the Petty Cash menu ends up with
 * exactly the ledger's money in, money out and balance.
 */
class ZohoPettyCashService
{
    public const STAGE = 'petty_cash';

    private const FUND_PREFIX = 'ZPC-';

    private const REQUEST_PREFIX = 'ZPC-R-';

    /** Everything the step's screen needs; with an account chosen, also what its ledger would become. */
    public function overview(ZohoMigrationBatch $batch, ?int $accountId): array
    {
        $tenantId = (int) $batch->tenant_id;
        $accounts = $this->accountOptions($tenantId);
        $account = $accountId ? $accounts->firstWhere('id', $accountId) : null;
        $analysis = $account ? $this->analyse($tenantId, (int) $account['id']) : null;

        return [
            'module_active' => $this->moduleActive($tenantId),
            'existing' => $this->existingRecords($tenantId),
            'accounts' => $accounts->values()->all(),
            'holders' => $this->holders($tenantId)->values()->all(),
            'expense_accounts' => $this->categoryAccountOptions($tenantId, $analysis)->values()->all(),
            'analysis' => $analysis ? $this->publicAnalysis($analysis) : null,
        ];
    }

    /**
     * Imports the chosen account's history. $categories maps each spending source (the account the money was
     * spent on) to a category name and its account: [['source_key' => '12', 'name' => 'Fuel', 'account_id' => 12], ...].
     */
    public function import(ZohoMigrationBatch $batch, int $accountId, ?int $holderId, array $categories, int $actorId): array
    {
        $tenantId = (int) $batch->tenant_id;
        $this->assertCanImport($batch);

        $account = $this->accountOptions($tenantId)->firstWhere('id', $accountId);
        if (!$account) {
            throw ValidationException::withMessages(['account_id' => 'Choose one of this company\'s cash accounts as the petty cash account.']);
        }
        if ($holderId && !$this->holders($tenantId)->contains('id', $holderId)) {
            throw ValidationException::withMessages(['holder_id' => 'Choose one of this company\'s users as the petty cash holder.']);
        }

        $analysis = $this->analyse($tenantId, $accountId);
        if ($analysis['line_count'] === 0) {
            throw ValidationException::withMessages(['account_id' => 'This account has no posted entries, so there is no petty cash history to show. Choose another account, or confirm that the company had no petty cash.']);
        }
        $plan = $this->categoryPlan($tenantId, $analysis, $categories);

        return DB::transaction(function () use ($batch, $tenantId, $account, $holderId, $analysis, $plan, $actorId): array {
            $stage = $batch->stages()->where('stage_key', self::STAGE)->lockForUpdate()->firstOrFail();
            if ($stage->status === 'completed') {
                throw ValidationException::withMessages(['stage' => 'This step is already completed.']);
            }
            // Checked again inside the lock: two imports at once must not both write.
            $existing = $this->existingRecords($tenantId);
            if ($existing['funds'] + $existing['requests'] + $existing['reimbursements'] > 0) {
                throw ValidationException::withMessages(['stage' => 'The Petty Cash menu already has records for this company, so nothing was imported.']);
            }

            $summary = $this->buildAndVerify($tenantId, $account, $analysis, $plan, $holderId, $actorId);

            setSetting(JournalService::PETTY_CASH_ACCOUNT_SETTING, (string) $account['id'], $tenantId);

            $summary += [
                'account_id' => $account['id'],
                'account' => trim($account['code'].' '.$account['name']),
                'holder_id' => $holderId,
                // Kept so the Manual journals step can rebuild the Petty Cash menu with the same choices.
                'category_choices' => $this->choicesFrom($plan),
                'money_in' => $analysis['money_in'],
                'money_out' => $analysis['money_out'],
                'balance' => $analysis['balance'],
            ];
            $stage->update([
                'status' => 'completed',
                'accepted_count' => $analysis['line_count'],
                'rejected_count' => 0,
                'warning_count' => 0,
                'completed_at' => now(),
                'completed_by' => $actorId,
                'summary' => $summary,
            ]);
            ZohoMigrationEvent::create([
                'batch_id' => $batch->id,
                'tenant_id' => $tenantId,
                'user_id' => $actorId,
                'stage_key' => self::STAGE,
                'event_type' => 'stage_imported',
                'message' => "Petty cash shown in the Petty Cash menu from {$summary['account']}: {$summary['funds']} top-ups (".number_format($analysis['money_in'], 2).") and {$summary['requests']} approved requests (".number_format($analysis['money_out'], 2)."), {$summary['categories_created']} new categories; balance ".number_format($analysis['balance'], 2).' matches the ledger. No journals were posted.',
                'metadata' => $summary,
            ]);

            return $summary;
        });
    }

    /**
     * Called when the Manual journals step is imported (it comes after this step). If those journals touched the
     * petty cash account, the records this step wrote are rebuilt from the full ledger with the client's earlier
     * choices, so the Petty Cash menu keeps matching the ledger. Spending on an account not seen before gets a
     * category named after that account. Runs inside the Manual journals import's transaction: if the Petty Cash
     * menu cannot be made to match, the journals are not imported either. Returns null when nothing changed.
     */
    public function refreshAfterJournals(ZohoMigrationBatch $batch, int $actorId): ?array
    {
        $tenantId = (int) $batch->tenant_id;
        $stage = $batch->stages()->where('stage_key', self::STAGE)->lockForUpdate()->first();
        $summary = (array) ($stage?->summary ?? []);
        // A sheet import keeps the client's own records: they are only checked against the books again.
        if ($stage && $stage->status === 'completed' && ($summary['source'] ?? null) === 'template') {
            return app(ZohoPettyCashTemplateService::class)->recheckAfterJournals($batch, $stage, $actorId);
        }
        if (!$stage || $stage->status !== 'completed' || empty($summary['account_id']) || !isset($summary['category_choices'])) {
            return null; // Not imported yet (it will read everything then), no petty cash, or kept existing records.
        }

        $account = $this->accountOptions($tenantId)->firstWhere('id', (int) $summary['account_id']);
        if (!$account) {
            throw new \RuntimeException('The petty cash account chosen in the Petty cash step no longer exists, so the Petty Cash menu could not be updated.');
        }
        $analysis = $this->analyse($tenantId, (int) $account['id']);
        $unchanged = $analysis['line_count'] === (int) $stage->accepted_count
            && abs($analysis['money_in'] - (float) $summary['money_in']) < 0.005
            && abs($analysis['money_out'] - (float) $summary['money_out']) < 0.005;
        if ($unchanged) {
            return null;
        }

        // Only what this step wrote is rebuilt; records entered by hand in the meantime are never touched.
        $handEntered = PettyCash::where('created_by', $tenantId)->where('pettycash_number', 'not like', self::FUND_PREFIX.'%')->count()
            + PettyCashRequest::where('created_by', $tenantId)->where('request_number', 'not like', self::REQUEST_PREFIX.'%')->count()
            + PettyCashReimbursement::where('created_by', $tenantId)->count();
        if ($handEntered > 0) {
            throw new \RuntimeException('These journals change the petty cash account, but the Petty Cash menu also has records entered by hand, so it could not be updated safely. Nothing was imported.');
        }

        $choices = (array) $summary['category_choices'];
        $categories = array_map(fn (array $source) => ['source_key' => $source['source_key']] + ($choices[$source['source_key']] ?? [
            'name' => $source['default_name'],
            'account_id' => $source['account_id'],
        ]), array_values($analysis['sources']));
        $plan = $this->categoryPlan($tenantId, $analysis, $categories, true);

        $requestIds = PettyCashRequest::where('created_by', $tenantId)->where('request_number', 'like', self::REQUEST_PREFIX.'%')->pluck('id');
        $fundIds = PettyCash::where('created_by', $tenantId)->where('pettycash_number', 'like', self::FUND_PREFIX.'%')->pluck('id');
        PettyCashExpense::where('created_by', $tenantId)->where(fn ($query) => $query->whereIn('request_id', $requestIds)->orWhereIn('pettycash_id', $fundIds))->delete();
        PettyCashRequest::whereIn('id', $requestIds)->delete();
        PettyCash::whereIn('id', $fundIds)->delete();

        $built = $this->buildAndVerify($tenantId, $account, $analysis, $plan, isset($summary['holder_id']) ? (int) $summary['holder_id'] : null, $actorId);
        $added = $analysis['line_count'] - (int) $stage->accepted_count;
        $summary = array_merge($summary, $built, [
            'category_choices' => $this->choicesFrom($plan),
            'money_in' => $analysis['money_in'],
            'money_out' => $analysis['money_out'],
            'balance' => $analysis['balance'],
            'added_by_manual_journals' => (int) ($summary['added_by_manual_journals'] ?? 0) + $added,
        ]);
        $stage->update(['accepted_count' => $analysis['line_count'], 'summary' => $summary]);
        ZohoMigrationEvent::create([
            'batch_id' => $batch->id,
            'tenant_id' => $tenantId,
            'user_id' => $actorId,
            'stage_key' => self::STAGE,
            'event_type' => 'petty_cash_refreshed',
            'message' => "Manual journals added {$added} petty cash entries; the Petty Cash menu now has {$built['funds']} top-ups (".number_format($analysis['money_in'], 2).") and {$built['requests']} approved requests (".number_format($analysis['money_out'], 2).'), balance '.number_format($analysis['balance'], 2).' matching the ledger.',
            'metadata' => ['added' => $added] + $built,
        ]);

        return $summary;
    }

    /**
     * Completes the step without importing: 'none' when the company had no petty cash, 'existing' when its
     * petty cash is already in the Petty Cash menu (entered by hand or imported earlier).
     */
    public function complete(ZohoMigrationBatch $batch, string $mode, int $actorId): array
    {
        $tenantId = (int) $batch->tenant_id;
        $existing = $this->existingRecords($tenantId);
        $records = $existing['funds'] + $existing['requests'] + $existing['reimbursements'];
        if ($mode === 'existing' && $records === 0) {
            throw ValidationException::withMessages(['mode' => 'The Petty Cash menu has no records for this company yet, so there is nothing to keep. Import the petty cash history instead.']);
        }
        if ($mode === 'none' && $records > 0) {
            throw ValidationException::withMessages(['mode' => 'The Petty Cash menu already has records for this company. Choose "Already in the Petty Cash menu" instead.']);
        }

        return DB::transaction(function () use ($batch, $tenantId, $mode, $existing, $actorId): array {
            $stage = $batch->stages()->where('stage_key', self::STAGE)->lockForUpdate()->firstOrFail();
            if ($stage->status === 'completed') {
                throw ValidationException::withMessages(['stage' => 'This step is already completed.']);
            }
            $summary = $mode === 'none'
                ? ['no_records_used' => true]
                : ['existing_records_used' => true] + $existing;
            $stage->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $actorId, 'summary' => $summary]);
            ZohoMigrationEvent::create([
                'batch_id' => $batch->id,
                'tenant_id' => $tenantId,
                'user_id' => $actorId,
                'stage_key' => self::STAGE,
                'event_type' => 'stage_completed_without_rows',
                'message' => $mode === 'none'
                    ? 'Confirmed that this company had no petty cash; nothing was imported.'
                    : "Kept the petty cash already in the Petty Cash menu ({$existing['funds']} funds, {$existing['requests']} requests, {$existing['reimbursements']} reimbursements); nothing was imported.",
                'metadata' => $summary,
            ]);

            return $summary;
        });
    }

    // ---------------------------------------------------------------------------------------------------------

    /**
     * Writes the categories, funds, requests and expenses, then proves the Petty Cash menu says exactly what the
     * ledger says and that the ledger was not touched; otherwise throws, so the caller's transaction rolls back.
     */
    private function buildAndVerify(int $tenantId, array $account, array $analysis, array $plan, ?int $holderId, int $actorId): array
    {
        $journalLinesBefore = DB::table('journal_entry_items')->where('account_id', $account['id'])->count();
        $journalsBefore = DB::table('journal_entries')->where('created_by', $tenantId)->count();

        $categoryIds = $this->saveCategories($plan, $tenantId, $actorId);
        $summary = $this->writeHistory($analysis, $categoryIds, $plan['by_source'], $holderId, $tenantId, $actorId);

        $funds = PettyCash::where('created_by', $tenantId);
        $added = round((float) (clone $funds)->sum('added_amount'), 2);
        $spent = round((float) (clone $funds)->sum('total_expense'), 2);
        $closing = round((float) (clone $funds)->orderByDesc('date')->orderByDesc('id')->value('closing_balance'), 2);
        $checks = [
            'money_in' => [$analysis['money_in'], $added],
            'money_out' => [$analysis['money_out'], $spent],
            'balance' => [$analysis['balance'], $closing],
            'journal_lines' => [$journalLinesBefore, DB::table('journal_entry_items')->where('account_id', $account['id'])->count()],
            'journals' => [$journalsBefore, DB::table('journal_entries')->where('created_by', $tenantId)->count()],
        ];
        foreach ($checks as $name => [$expected, $actual]) {
            if (abs((float) $expected - (float) $actual) > 0.004) {
                throw new \RuntimeException("The petty cash records do not match the ledger ({$name}: ledger {$expected}, petty cash {$actual}), so nothing was saved.");
            }
        }

        return $summary;
    }

    /** The client's category choices per spending source, in the form import() accepts. */
    private function choicesFrom(array $plan): array
    {
        $choices = [];
        foreach ($plan['by_source'] as $key => $lower) {
            $choices[(string) $key] = ['name' => $plan['by_name'][$lower]['name'], 'account_id' => $plan['by_name'][$lower]['account_id']];
        }

        return $choices;
    }

    private function assertCanImport(ZohoMigrationBatch $batch): void
    {
        $tenantId = (int) $batch->tenant_id;
        if (!$this->moduleActive($tenantId)) {
            throw ValidationException::withMessages(['stage' => 'The Petty Cash module is not active for this company.']);
        }
        $existing = $this->existingRecords($tenantId);
        if ($existing['funds'] + $existing['requests'] + $existing['reimbursements'] > 0) {
            throw ValidationException::withMessages(['stage' => 'The Petty Cash menu already has records for this company, so the history was not imported (it would be shown twice). Choose "Already in the Petty Cash menu" to complete this step.']);
        }
    }

    public function moduleActive(int $tenantId): bool
    {
        return function_exists('Module_is_active') && (bool) Module_is_active('PettyCashManagement', $tenantId);
    }

    public function existingRecords(int $tenantId): array
    {
        return [
            'funds' => PettyCash::where('created_by', $tenantId)->count(),
            'requests' => PettyCashRequest::where('created_by', $tenantId)->count(),
            'reimbursements' => PettyCashReimbursement::where('created_by', $tenantId)->count(),
            'categories' => PettyCashCategory::where('created_by', $tenantId)->count(),
        ];
    }

    /**
     * Accounts that can be the petty cash account: the company's bank and cash accounts (with their ledger
     * account), plus account 1005, the ERP's default petty cash account. Keyed by chart account id.
     */
    public function accountOptions(int $tenantId): Collection
    {
        $banks = BankAccount::where('created_by', $tenantId)->whereNotNull('gl_account_id')->with('glAccount:id,account_code,account_name')->get();
        $options = $banks->filter(fn (BankAccount $bank) => $bank->glAccount)->map(fn (BankAccount $bank) => [
            'id' => (int) $bank->gl_account_id,
            'code' => (string) $bank->glAccount->account_code,
            'name' => (string) $bank->glAccount->account_name,
            'bank_account_id' => (int) $bank->id,
            'bank_account_name' => (string) $bank->account_name,
            'account_type' => (string) ($bank->account_type ?? ''),
        ]);
        $default = ChartOfAccount::where('created_by', $tenantId)->where('account_code', '1005')->first();
        if ($default && !$options->contains('id', (int) $default->id)) {
            $options->push(['id' => (int) $default->id, 'code' => (string) $default->account_code, 'name' => (string) $default->account_name, 'bank_account_id' => null, 'bank_account_name' => null, 'account_type' => '']);
        }

        $counts = DB::table('journal_entry_items as i')
            ->join('journal_entries as je', 'je.id', '=', 'i.journal_entry_id')
            ->where('je.created_by', $tenantId)->where('je.status', 'posted')
            ->whereIn('i.account_id', $options->pluck('id')->all())
            ->groupBy('i.account_id')
            ->selectRaw('i.account_id, COUNT(*) as line_count, SUM(i.debit_amount) - SUM(i.credit_amount) as balance')
            ->get()->keyBy('account_id');

        return $options->unique('id')->map(fn (array $option) => $option + [
            'lines' => (int) ($counts[$option['id']]->line_count ?? 0),
            'balance' => round((float) ($counts[$option['id']]->balance ?? 0), 2),
            'suggested' => Str::contains(Str::lower($option['name'].' '.$option['bank_account_name']), 'petty') || $option['code'] === '1005',
        ])->sortBy([['suggested', 'desc'], ['code', 'asc']])->values();
    }

    /** The people a petty cash request can belong to, as in the Petty Cash menu's own forms. */
    public function holders(int $tenantId): Collection
    {
        return User::where('created_by', $tenantId)->emp()->orderBy('name')->get(['id', 'name'])
            ->map(fn (User $user) => ['id' => (int) $user->id, 'name' => (string) $user->name]);
    }

    /** Accounts a category may use: the ones the Petty Cash menu offers, plus every account the money was spent on. */
    private function categoryAccountOptions(int $tenantId, ?array $analysis): Collection
    {
        $options = ChartOfAccount::billAccountOptions($tenantId)->map(fn ($account) => ['id' => (int) $account->id, 'code' => (string) $account->account_code, 'name' => (string) $account->account_name]);
        $sourceIds = collect($analysis['sources'] ?? [])->pluck('account_id')->filter()->map(fn ($id) => (int) $id)->diff($options->pluck('id'))->values();
        if ($sourceIds->isNotEmpty()) {
            $options = $options->concat(ChartOfAccount::where('created_by', $tenantId)->whereIn('id', $sourceIds)->get(['id', 'account_code', 'account_name'])
                ->map(fn ($account) => ['id' => (int) $account->id, 'code' => (string) $account->account_code, 'name' => (string) $account->account_name]));
        }

        return $options->unique('id')->sortBy('code')->values();
    }

    /**
     * Reads every posted line of the petty cash account, oldest first (top-ups before spending on the same day),
     * and works out where each top-up came from and what each spend was for.
     */
    public function analyse(int $tenantId, int $accountId): array
    {
        $lines = DB::table('journal_entry_items as i')
            ->join('journal_entries as je', 'je.id', '=', 'i.journal_entry_id')
            ->where('i.account_id', $accountId)
            ->where('je.created_by', $tenantId)
            ->where('je.status', 'posted')
            ->orderBy('je.journal_date')
            ->orderByRaw('CASE WHEN i.debit_amount > 0 THEN 0 ELSE 1 END')
            ->orderBy('je.id')->orderBy('i.id')
            ->get(['i.id', 'i.journal_entry_id', 'i.debit_amount', 'i.credit_amount', 'je.journal_number', 'je.journal_date', 'je.description']);

        // The other lines of the same journals tell where the money came from or went to.
        $others = DB::table('journal_entry_items')
            ->whereIn('journal_entry_id', $lines->pluck('journal_entry_id')->unique()->all())
            ->where('account_id', '<>', $accountId)
            ->orderBy('id')
            ->get(['journal_entry_id', 'account_id', 'debit_amount', 'credit_amount'])
            ->groupBy('journal_entry_id');
        $bankByLedger = BankAccount::where('created_by', $tenantId)->whereNotNull('gl_account_id')->get(['id', 'gl_account_id', 'account_name'])->keyBy('gl_account_id');

        $entries = [];
        $sources = [];
        $moneyIn = 0.0;
        $moneyOut = 0.0;
        $running = 0.0;
        $seenTopUp = false;
        $spendBeforeTopUp = false;
        $lowest = 0.0;

        foreach ($lines as $line) {
            $debit = round((float) $line->debit_amount, 2);
            $credit = round((float) $line->credit_amount, 2);
            if ($debit <= 0 && $credit <= 0) {
                continue;
            }
            $journalOthers = $others->get($line->journal_entry_id, collect());
            $base = [
                'date' => substr((string) $line->journal_date, 0, 10),
                'journal_number' => (string) $line->journal_number,
                'description' => trim(preg_replace('/\s+/', ' ', (string) $line->description)),
            ];

            if ($debit > 0) {
                $from = $journalOthers->where('credit_amount', '>', 0)->sortByDesc('credit_amount')->first();
                $entries[] = $base + ['kind' => 'in', 'amount' => $debit, 'bank_account_id' => $from ? ($bankByLedger[$from->account_id]->id ?? null) : null];
                $moneyIn = round($moneyIn + $debit, 2);
                $running = round($running + $debit, 2);
                $seenTopUp = true;
                continue;
            }

            // A spend paid for several accounts is split into one part per account when the parts add up.
            $parts = $journalOthers->where('debit_amount', '>', 0)->sortByDesc('debit_amount')->values();
            if ($parts->isEmpty()) {
                $parts = collect([['account_id' => null, 'amount' => $credit]]);
            } elseif (abs(round((float) $parts->sum('debit_amount'), 2) - $credit) > 0.004) {
                $parts = collect([['account_id' => (int) $parts->first()->account_id, 'amount' => $credit]]);
            } else {
                $parts = $parts->map(fn ($part) => ['account_id' => (int) $part->account_id, 'amount' => round((float) $part->debit_amount, 2)]);
            }
            foreach ($parts as $part) {
                $key = $part['account_id'] ? (string) $part['account_id'] : 'none';
                $sources[$key] ??= ['source_key' => $key, 'account_id' => $part['account_id'], 'count' => 0, 'amount' => 0.0];
                $sources[$key]['count']++;
                $sources[$key]['amount'] = round($sources[$key]['amount'] + $part['amount'], 2);
            }
            $entries[] = $base + ['kind' => 'out', 'amount' => $credit, 'parts' => $parts->values()->all()];
            $spendBeforeTopUp = $spendBeforeTopUp || !$seenTopUp;
            $moneyOut = round($moneyOut + $credit, 2);
            $running = round($running - $credit, 2);
            $lowest = min($lowest, $running);
        }

        // Name and classify each source: an expense, money returned to a bank or cash account, or unknown.
        $accounts = ChartOfAccount::where('created_by', $tenantId)->whereIn('id', collect($sources)->pluck('account_id')->filter()->all())->get(['id', 'account_code', 'account_name'])->keyBy('id');
        foreach ($sources as $key => $source) {
            $account = $source['account_id'] ? $accounts->get($source['account_id']) : null;
            $bank = $source['account_id'] ? $bankByLedger->get($source['account_id']) : null;
            $kind = !$account ? 'unknown' : ($bank ? 'returned' : 'spend');
            $sources[$key] += [
                'account_code' => (string) ($account->account_code ?? ''),
                'account_name' => (string) ($account->account_name ?? ''),
                'kind' => $kind,
                'default_name' => match ($kind) {
                    'returned' => 'Returned to '.($bank->account_name ?: $account->account_name),
                    'unknown' => 'Other',
                    default => (string) $account->account_name,
                },
            ];
        }
        uasort($sources, fn (array $a, array $b) => [$a['kind'] === 'spend' ? 0 : 1, -$a['amount']] <=> [$b['kind'] === 'spend' ? 0 : 1, -$b['amount']]);

        return [
            'account_id' => $accountId,
            'entries' => $entries,
            'sources' => $sources,
            'line_count' => count($entries),
            'top_ups' => count(array_filter($entries, fn (array $entry) => $entry['kind'] === 'in')),
            'spends' => array_sum(array_map(fn (array $entry) => $entry['kind'] === 'out' ? count($entry['parts']) : 0, $entries)),
            'money_in' => $moneyIn,
            'money_out' => $moneyOut,
            'balance' => round($moneyIn - $moneyOut, 2),
            'spend_before_top_up' => $spendBeforeTopUp,
            'went_negative' => $lowest < -0.004,
            'first_date' => $entries[0]['date'] ?? null,
            'last_date' => $entries ? end($entries)['date'] : null,
        ];
    }

    private function publicAnalysis(array $analysis): array
    {
        $public = $analysis;
        unset($public['entries']);
        $public['sources'] = array_values($analysis['sources']);

        return $public;
    }

    /**
     * Checks the client's category choices against the ledger's spending sources. Returns the categories to
     * use (one per distinct name) and, per source, the category name it goes to.
     */
    private function categoryPlan(int $tenantId, array $analysis, array $categories, bool $automatic = false): array
    {
        $allowed = $this->categoryAccountOptions($tenantId, $analysis)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $given = collect($categories)->keyBy(fn ($category) => (string) ($category['source_key'] ?? ''));
        $errors = [];
        $byName = [];
        $bySource = [];

        foreach ($analysis['sources'] as $key => $source) {
            $choice = $given->get((string) $key);
            $label = $source['account_name'] ?: 'spending with no other account';
            $name = Str::limit(trim(preg_replace('/\s+/', ' ', (string) ($choice['name'] ?? ''))), 255, '');
            $accountId = (int) ($choice['account_id'] ?? 0);
            if ($automatic) {
                // Rebuilding after Manual journals: nobody is there to answer, so never stop on a choice. A category
                // without a usable account is kept without one (it needs an account before a new approval), and a
                // name already used with another account gets the account code added.
                $name = $name !== '' ? $name : ($source['default_name'] ?: 'Other');
                $accountId = in_array($accountId, $allowed, true) ? $accountId : null;
                if (isset($byName[mb_strtolower($name)]) && $byName[mb_strtolower($name)]['account_id'] !== $accountId) {
                    $name = Str::limit($name.' ('.($source['account_code'] ?: 'other').')', 255, '');
                }
                $byName[mb_strtolower($name)] ??= ['name' => $name, 'account_id' => $accountId];
                $bySource[(string) $key] = mb_strtolower($name);
                continue;
            }
            if (!$choice || $name === '') {
                $errors[] = "Enter a category name for the money spent on {$label}.";
                continue;
            }
            if (!in_array($accountId, $allowed, true)) {
                $errors[] = "Choose the account for the category \"{$name}\".";
                continue;
            }
            $lower = mb_strtolower($name);
            if (isset($byName[$lower]) && $byName[$lower]['account_id'] !== $accountId) {
                $errors[] = "The category \"{$name}\" is given two different accounts. Use one account, or give the rows different names.";
                continue;
            }
            $byName[$lower] ??= ['name' => $name, 'account_id' => $accountId];
            $bySource[(string) $key] = $lower;
        }

        // A category that already exists with this name is reused, but only if it posts to the same account.
        foreach ($automatic ? [] : $byName as $lower => $category) {
            $existing = PettyCashCategory::where('created_by', $tenantId)->whereRaw('LOWER(name) = ?', [$lower])->first();
            if ($existing && $existing->account_id && (int) $existing->account_id !== $category['account_id']) {
                $errors[] = "A petty cash category \"{$existing->name}\" already exists with another account. Choose that account, or use a different name.";
            }
        }

        if ($errors) {
            throw ValidationException::withMessages(['categories' => array_values(array_unique($errors))]);
        }

        return ['by_name' => $byName, 'by_source' => $bySource];
    }

    /** Creates the categories that do not exist yet. Returns lower-case name → category id. */
    private function saveCategories(array $plan, int $tenantId, int $actorId): array
    {
        $ids = [];
        $created = 0;
        foreach ($plan['by_name'] as $lower => $category) {
            $existing = PettyCashCategory::where('created_by', $tenantId)->whereRaw('LOWER(name) = ?', [$lower])->first();
            if ($existing) {
                if (!$existing->account_id) {
                    $existing->update(['account_id' => $category['account_id']]);
                }
                $ids[$lower] = (int) $existing->id;
                continue;
            }
            $ids[$lower] = (int) PettyCashCategory::create([
                'name' => $category['name'],
                'account_id' => $category['account_id'],
                'creator_id' => $actorId,
                'created_by' => $tenantId,
            ])->id;
            $created++;
        }
        $ids['__created'] = $created;

        return $ids;
    }

    /**
     * Writes the funds, requests and expenses. Saved directly: the approval events that post journals are not
     * dispatched, because the ledger already has these amounts.
     */
    private function writeHistory(array $analysis, array $categoryIds, array $bySource, ?int $holderId, int $tenantId, int $actorId): array
    {
        $balance = 0.0;
        $fund = null;
        $fundNumber = 0;
        $requestNumber = 0;
        $requests = 0;

        foreach ($analysis['entries'] as $entry) {
            $remarks = Str::limit(trim(($entry['description'] ?: 'Imported petty cash').' ['.$entry['journal_number'].']'), 250);

            if ($entry['kind'] === 'in') {
                $fund = $this->newFund(sprintf('%s%04d', self::FUND_PREFIX, ++$fundNumber), $entry['date'], $balance, $entry['amount'], $entry['bank_account_id'], $remarks, $tenantId, $actorId);
                $balance = round($balance + $entry['amount'], 2);
                continue;
            }

            // Spending before the first top-up (an opening balance Zoho carried) gets an empty opening fund to sit in.
            $fund ??= $this->newFund(sprintf('%s%04d', self::FUND_PREFIX, ++$fundNumber), $entry['date'], 0.0, 0.0, null, 'Opening petty cash (spending before the first top-up)', $tenantId, $actorId);

            foreach ($entry['parts'] as $part) {
                $key = $part['account_id'] ? (string) $part['account_id'] : 'none';
                $request = new PettyCashRequest();
                $request->forceFill([
                    'request_number' => sprintf('%s%05d', self::REQUEST_PREFIX, ++$requestNumber),
                    'request_date' => $entry['date'],
                    'user_id' => $holderId,
                    'categorie_id' => $categoryIds[$bySource[$key]],
                    'requested_amount' => $part['amount'],
                    'status' => '1',
                    'remarks' => $remarks,
                    'approved_at' => $entry['date'],
                    'approved_by' => null,
                    'approved_amount' => $part['amount'],
                    'creator_id' => $actorId,
                    'created_by' => $tenantId,
                ])->save();

                $expense = new PettyCashExpense();
                $expense->forceFill([
                    'pettycash_id' => $fund->id,
                    'request_id' => $request->id,
                    'type' => 'pettycash',
                    'amount' => $part['amount'],
                    'remarks' => $remarks,
                    'status' => 1,
                    'approved_at' => $entry['date'],
                    'approved_by' => null,
                    'creator_id' => $actorId,
                    'created_by' => $tenantId,
                ])->save();

                $fund->total_expense = round((float) $fund->total_expense + $part['amount'], 2);
                $fund->closing_balance = round((float) $fund->closing_balance - $part['amount'], 2);
                $balance = round($balance - $part['amount'], 2);
                $requests++;
            }
            $fund->save();
        }

        return ['funds' => $fundNumber, 'requests' => $requests, 'categories_created' => $categoryIds['__created']];
    }

    private function newFund(string $number, string $date, float $opening, float $added, ?int $bankAccountId, string $remarks, int $tenantId, int $actorId): PettyCash
    {
        $fund = new PettyCash();
        $fund->forceFill([
            'pettycash_number' => $number,
            'date' => $date,
            'opening_balance' => $opening,
            'added_amount' => $added,
            'total_balance' => round($opening + $added, 2),
            'total_expense' => 0,
            'closing_balance' => round($opening + $added, 2),
            'status' => 1,
            'remarks' => $remarks,
            'bank_account_id' => $bankAccountId,
            'creator_id' => $actorId,
            'created_by' => $tenantId,
        ])->save();

        return $fund;
    }
}
