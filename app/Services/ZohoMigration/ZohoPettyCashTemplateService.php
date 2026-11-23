<?php

namespace App\Services\ZohoMigration;

use App\Models\User;
use App\Models\ZohoMigrationBatch;
use App\Models\ZohoMigrationEvent;
use App\Models\ZohoMigrationStage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Services\JournalService;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;
use Workdo\PettyCashManagement\Models\PettyCashReimbursement;
use Workdo\PettyCashManagement\Models\PettyCashRequest;

/**
 * The Petty cash step's second option, for clients whose old ERP had its own petty cash section: a Wazely sheet with
 * one row per top-up, request or reimbursement (date, person, category, amount, status, their own number) is imported
 * straight into the Petty Cash menu. Nothing is posted: the money is already in the books from the other steps.
 *
 * The approved amounts are compared with the chosen petty cash account in the books. When Manual journals (step 23)
 * are already imported they must match exactly; before that, the journals that carry an old ERP's petty cash are
 * usually still to come, so the difference is shown, saved with the step, and checked again when step 23 is imported.
 */
class ZohoPettyCashTemplateService
{
    public const HEADERS = ['type', 'number', 'date', 'person', 'category', 'category_account_code', 'amount', 'status', 'approved_amount', 'description', 'rejection_reason'];

    private const REQUIRED = ['type', 'date', 'amount'];

    private const TYPES = [
        'top_up' => 'top_up', 'topup' => 'top_up', 'top-up' => 'top_up', 'top up' => 'top_up', 'fund' => 'top_up', 'petty cash' => 'top_up',
        'request' => 'request', 'petty cash request' => 'request', 'expense' => 'request',
        'reimbursement' => 'reimbursement', 'reimburse' => 'reimbursement', 'claim' => 'reimbursement',
    ];

    private const STATUSES = ['approved' => '1', 'approve' => '1', 'paid' => '1', '1' => '1', 'pending' => '0', 'draft' => '0', '0' => '0', 'rejected' => '2', 'reject' => '2', '2' => '2'];

    private const PREFIX = ['top_up' => 'ZPC-', 'request' => 'ZPC-R-', 'reimbursement' => 'ZPC-RB-'];

    public function __construct(
        private readonly ZohoPettyCashService $pettyCash,
        private readonly ZohoManualSpreadsheet $spreadsheets,
    ) {
    }

    /** The blank template, with the company's people and accounts on a reference sheet. */
    public function template(ZohoMigrationBatch $batch, string $format): string
    {
        $tenantId = (int) $batch->tenant_id;
        $people = $this->people($tenantId)->pluck('name')->all();
        $accounts = ChartOfAccount::where('created_by', $tenantId)->where('is_active', true)->orderBy('account_code')->get(['account_code', 'account_name'])
            ->map(fn ($account) => $account->account_code.' '.$account->account_name)->all();
        $reference = [['person', 'category_account_code']];
        for ($index = 0; $index < max(count($people), count($accounts)); $index++) {
            $reference[] = [$people[$index] ?? '', $accounts[$index] ?? ''];
        }

        return $this->spreadsheets->template(self::HEADERS, ['request', 'REQ-0001', '2026-01-05', $people[0] ?? '', 'Fuel', '', '150', 'approved', '', 'Fuel for delivery van', ''], [
            'Fill one row per petty cash top-up, request or reimbursement from your old system. Delete the example row before uploading.',
            'type: top_up (money put into petty cash), request (spent from petty cash) or reimbursement (paid back to a person).',
            'number: your own number from the old system (optional; one is made if empty). It must not repeat for the same type.',
            'date: YYYY-MM-DD, for example 2026-01-05 (Excel dates are also accepted).',
            'person: the name or email of a user in Wazely (see the "ERP names" sheet). Optional; add missing people as users first.',
            'category: required for requests and reimbursements. New category names are created; existing ones are reused.',
            'category_account_code: optional. The account the category posts to (see the "ERP names" sheet). Without it you choose the account on the screen.',
            'amount: the amount asked for, more than zero. approved_amount: optional, the amount approved (defaults to amount).',
            'status: approved, pending or rejected (top-ups are always approved). rejection_reason is only for rejected rows.',
            'Nothing is posted to the accounts: the money is already in the books from the other steps. Spreadsheet formulas are not accepted.',
        ], $format, ['ERP names' => $reference]);
    }

    /** Checks the sheet and shows what would be imported, without saving anything. */
    public function preview(ZohoMigrationBatch $batch, string $path, ?int $accountId): array
    {
        $tenantId = (int) $batch->tenant_id;
        $parsed = $this->parse($tenantId, $path);

        return [
            'rows' => count($parsed['rows']),
            'errors' => $parsed['errors'],
            'totals' => $parsed['totals'],
            'categories' => array_values($parsed['categories']),
            'category_accounts' => $this->categoryAccountOptions($tenantId)->values()->all(),
            'ledger' => $accountId ? $this->ledgerCheck($batch, $accountId, $parsed['totals']) : null,
        ];
    }

    /** Imports the sheet. $categories: [['name' => 'Fuel', 'account_id' => 12], ...] for every category in the sheet. */
    public function import(ZohoMigrationBatch $batch, string $path, int $accountId, array $categories, int $actorId): array
    {
        $tenantId = (int) $batch->tenant_id;
        if (!$this->pettyCash->moduleActive($tenantId)) {
            throw ValidationException::withMessages(['stage' => 'The Petty Cash module is not active for this company.']);
        }
        $account = $this->pettyCash->accountOptions($tenantId)->firstWhere('id', $accountId);
        if (!$account) {
            throw ValidationException::withMessages(['account_id' => 'Choose one of this company\'s cash accounts as the petty cash account.']);
        }

        $parsed = $this->parse($tenantId, $path);
        if ($parsed['errors']) {
            throw ValidationException::withMessages(['file' => array_map(fn (array $error) => "Row {$error['row']}: {$error['message']}", array_slice($parsed['errors'], 0, 20))]);
        }
        if (!$parsed['rows']) {
            throw ValidationException::withMessages(['file' => 'The sheet has no rows to import.']);
        }

        // Every category needs an account, chosen on the screen or given in the sheet.
        $allowed = $this->categoryAccountOptions($tenantId)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $given = collect($categories)->keyBy(fn ($category) => mb_strtolower(trim((string) ($category['name'] ?? ''))));
        $categoryAccounts = [];
        $errors = [];
        foreach ($parsed['categories'] as $lower => $category) {
            $accountChoice = (int) ($given[$lower]['account_id'] ?? $category['account_id'] ?? 0);
            if (!in_array($accountChoice, $allowed, true)) {
                $errors[] = "Choose the account for the category \"{$category['name']}\".";
                continue;
            }
            if ($category['existing_account_id'] && $category['existing_account_id'] !== $accountChoice) {
                $errors[] = "The category \"{$category['name']}\" already exists with another account. Choose that account.";
                continue;
            }
            $categoryAccounts[$lower] = $accountChoice;
        }
        if ($errors) {
            throw ValidationException::withMessages(['categories' => $errors]);
        }

        $ledger = $this->ledgerCheck($batch, $accountId, $parsed['totals']);
        if (!$ledger['matches'] && !$ledger['journals_pending']) {
            throw ValidationException::withMessages(['file' => "The approved amounts in the sheet do not match the petty cash account in the books (money in: sheet {$this->money($parsed['totals']['money_in'])}, books {$this->money($ledger['money_in'])}; money out: sheet {$this->money($parsed['totals']['money_out'])}, books {$this->money($ledger['money_out'])}). Nothing was imported."]);
        }

        return DB::transaction(function () use ($batch, $tenantId, $account, $parsed, $categoryAccounts, $ledger, $actorId): array {
            $stage = $batch->stages()->where('stage_key', ZohoPettyCashService::STAGE)->lockForUpdate()->firstOrFail();
            if ($stage->status === 'completed') {
                throw ValidationException::withMessages(['stage' => 'This step is already completed.']);
            }
            $existing = $this->pettyCash->existingRecords($tenantId);
            if ($existing['funds'] + $existing['requests'] + $existing['reimbursements'] > 0) {
                throw ValidationException::withMessages(['stage' => 'The Petty Cash menu already has records for this company, so the sheet was not imported (it would be shown twice). Choose "Keep the existing petty cash" instead.']);
            }

            $journalsBefore = DB::table('journal_entries')->where('created_by', $tenantId)->count();
            $categoryIds = $this->saveCategories($parsed['categories'], $categoryAccounts, $tenantId, $actorId);
            $counts = $this->write($parsed['rows'], $categoryIds, $tenantId, $actorId);

            // The menu must hold exactly the sheet's approved amounts, and nothing may have been posted.
            $funds = PettyCash::where('created_by', $tenantId);
            $added = round((float) (clone $funds)->sum('added_amount'), 2);
            $spent = round((float) (clone $funds)->sum('total_expense'), 2);
            if (abs($added - $parsed['totals']['money_in']) > 0.004 || abs($spent - $parsed['totals']['money_out']) > 0.004
                || $journalsBefore !== DB::table('journal_entries')->where('created_by', $tenantId)->count()) {
                throw new \RuntimeException('The petty cash records do not add up to the sheet, so nothing was saved.');
            }

            setSetting(JournalService::PETTY_CASH_ACCOUNT_SETTING, (string) $account['id'], $tenantId);

            $summary = $counts + [
                'source' => 'template',
                'account_id' => $account['id'],
                'account' => trim($account['code'].' '.$account['name']),
                'money_in' => $parsed['totals']['money_in'],
                'money_out' => $parsed['totals']['money_out'],
                'balance' => $parsed['totals']['balance'],
                'ledger_check' => $ledger,
            ];
            $stage->update([
                'status' => 'completed',
                'accepted_count' => count($parsed['rows']),
                'rejected_count' => 0,
                'warning_count' => $ledger['matches'] ? 0 : 1,
                'completed_at' => now(),
                'completed_by' => $actorId,
                'summary' => $summary,
            ]);
            ZohoMigrationEvent::create([
                'batch_id' => $batch->id,
                'tenant_id' => $tenantId,
                'user_id' => $actorId,
                'stage_key' => ZohoPettyCashService::STAGE,
                'event_type' => 'stage_imported',
                'message' => 'Petty cash sheet imported into the Petty Cash menu: '.$this->count($counts['funds'], 'top-up').', '.$this->count($counts['requests'], 'request').' and '.$this->count($counts['reimbursements'], 'reimbursement')." ({$counts['pending']} pending, {$counts['rejected']} rejected), ".$this->count($counts['categories_created'], 'new category', 'new categories').'. '
                    .($ledger['matches'] ? 'Approved amounts match '.$summary['account'].' in the books.' : 'The books do not match yet; they are checked again when Manual journals are imported.').' No journals were posted.',
                'metadata' => $summary,
            ]);

            return $summary;
        });
    }

    /** After Manual journals (step 23): compares the sheet's approved amounts with the books again and records the result. */
    public function recheckAfterJournals(ZohoMigrationBatch $batch, ZohoMigrationStage $stage, int $actorId): array
    {
        $summary = (array) $stage->summary;
        $ledger = $this->ledgerCheck($batch, (int) $summary['account_id'], ['money_in' => (float) $summary['money_in'], 'money_out' => (float) $summary['money_out']], true);
        $summary['ledger_check'] = $ledger;
        $stage->update(['summary' => $summary, 'warning_count' => $ledger['matches'] ? 0 : 1]);
        ZohoMigrationEvent::create([
            'batch_id' => $batch->id,
            'tenant_id' => $batch->tenant_id,
            'user_id' => $actorId,
            'stage_key' => ZohoPettyCashService::STAGE,
            'event_type' => 'petty_cash_rechecked',
            'message' => $ledger['matches']
                ? 'After Manual journals, the Petty Cash menu matches '.$summary['account'].' in the books.'
                : "After Manual journals, the Petty Cash menu still differs from {$summary['account']} in the books (money in: menu {$this->money($summary['money_in'])}, books {$this->money($ledger['money_in'])}; money out: menu {$this->money($summary['money_out'])}, books {$this->money($ledger['money_out'])}). Check the sheet against the old system.",
            'metadata' => $ledger,
        ]);

        return $summary;
    }

    // ---------------------------------------------------------------------------------------------------------

    /**
     * Compares approved amounts with the petty cash account in the books. journals_pending is true while the
     * Manual journals step (which comes later) is not yet imported, so a difference may still be filled in.
     */
    private function ledgerCheck(ZohoMigrationBatch $batch, int $accountId, array $totals, bool $journalsDone = false): array
    {
        $analysis = $this->pettyCash->analyse((int) $batch->tenant_id, $accountId);
        $journalsPending = !$journalsDone && $batch->stages()->where('stage_key', 'accounting')->value('status') !== 'completed';
        $matches = abs($analysis['money_in'] - (float) $totals['money_in']) < 0.005 && abs($analysis['money_out'] - (float) $totals['money_out']) < 0.005;

        return [
            'money_in' => $analysis['money_in'],
            'money_out' => $analysis['money_out'],
            'balance' => $analysis['balance'],
            'matches' => $matches,
            'journals_pending' => $journalsPending,
        ];
    }

    /** Reads and checks every row. Returns rows ready to write, row errors, totals and the categories used. */
    private function parse(int $tenantId, string $path): array
    {
        try {
            $sheet = $this->spreadsheets->read($path);
        } catch (\Throwable $exception) {
            throw ValidationException::withMessages(['file' => $exception instanceof \RuntimeException ? $exception->getMessage() : 'The file could not be read. Upload the template as XLSX or CSV.']);
        }

        $normalize = fn (string $value): string => trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($value))), '_');
        $columns = [];
        foreach ($sheet['headers'] as $column => $label) {
            $columns[$normalize($label)] ??= $column;
        }
        $missing = array_values(array_diff(self::REQUIRED, array_keys($columns)));
        if ($missing) {
            throw ValidationException::withMessages(['file' => 'The file is missing these columns: '.implode(', ', $missing).'. Download the template to see the expected columns.']);
        }
        $formulaRows = array_column(array_filter($sheet['rows'], fn (array $row) => $row['formula']), 'row_number');
        if ($formulaRows) {
            throw ValidationException::withMessages(['file' => 'Spreadsheet formulas are not accepted (rows '.implode(', ', array_slice($formulaRows, 0, 10)).'). Paste values instead, then upload again.']);
        }

        $people = $this->people($tenantId);
        $accountsByCode = ChartOfAccount::where('created_by', $tenantId)->get(['id', 'account_code'])->keyBy(fn ($account) => mb_strtolower((string) $account->account_code));
        $existingCategories = PettyCashCategory::where('created_by', $tenantId)->get(['id', 'name', 'account_id'])->keyBy(fn ($category) => mb_strtolower($category->name));
        $rows = [];
        $errors = [];
        $categories = [];
        $numbers = [];
        $totals = ['top_ups' => 0, 'money_in' => 0.0, 'requests' => 0, 'reimbursements' => 0, 'approved' => 0, 'pending' => 0, 'rejected' => 0, 'money_out' => 0.0, 'balance' => 0.0];

        foreach ($sheet['rows'] as $sheetRow) {
            $value = fn (string $field): string => isset($columns[$field]) ? $this->cell($sheetRow['values'][$columns[$field]] ?? null) : '';
            $rowNumber = (int) $sheetRow['row_number'];
            $rowErrors = [];

            $type = self::TYPES[mb_strtolower($value('type'))] ?? null;
            if (!$type) {
                $rowErrors[] = "type \"{$value('type')}\" must be top_up, request or reimbursement.";
            }
            $date = $this->date($sheetRow['values'][$columns['date']] ?? null);
            if (!$date) {
                $rowErrors[] = "date \"{$value('date')}\" must be a date like 2026-01-05.";
            }
            $amount = $this->amount($value('amount'));
            if ($amount === null || $amount <= 0) {
                $rowErrors[] = 'amount must be a number more than zero.';
            }
            $statusText = mb_strtolower($value('status'));
            $status = $statusText === '' ? '1' : (self::STATUSES[$statusText] ?? null);
            if ($status === null) {
                $rowErrors[] = "status \"{$value('status')}\" must be approved, pending or rejected.";
            } elseif ($type === 'top_up' && $status !== '1') {
                $rowErrors[] = 'a top-up is always approved; leave its status empty or "approved".';
            }
            $approvedAmount = $value('approved_amount') === '' ? $amount : $this->amount($value('approved_amount'));
            if ($status === '1' && ($approvedAmount === null || $approvedAmount <= 0)) {
                $rowErrors[] = 'approved_amount must be a number more than zero.';
            }

            $personText = $value('person');
            $personId = null;
            if ($personText !== '') {
                $matches = $people->filter(fn (array $person) => mb_strtolower($person['name']) === mb_strtolower($personText) || mb_strtolower($person['email']) === mb_strtolower($personText));
                if ($matches->count() === 1) {
                    $personId = $matches->first()['id'];
                } else {
                    $rowErrors[] = $matches->isEmpty()
                        ? "person \"{$personText}\" is not a user in Wazely. Add them as a user first, or use their email."
                        : "more than one user is called \"{$personText}\". Use their email instead.";
                }
            }

            $categoryName = Str::limit(trim(preg_replace('/\s+/', ' ', $value('category'))), 255, '');
            $categoryKey = mb_strtolower($categoryName);
            if ($type && $type !== 'top_up' && $categoryName === '') {
                $rowErrors[] = 'category is required for a request or reimbursement.';
            }
            $codeText = $value('category_account_code');
            $codeAccountId = null;
            if ($codeText !== '') {
                // Accepts "5110" or "5110 Fuel" as copied from the reference sheet.
                $codeAccountId = $accountsByCode->get(mb_strtolower(strtok($codeText, ' ')))?->id;
                if (!$codeAccountId) {
                    $rowErrors[] = "category_account_code \"{$codeText}\" is not an account code in Wazely.";
                }
            }

            $number = $value('number');
            if ($number !== '' && $type) {
                $numberKey = $type.'|'.mb_strtolower($number);
                if (isset($numbers[$numberKey])) {
                    $rowErrors[] = "number \"{$number}\" is used twice for the same type (rows {$numbers[$numberKey]} and {$rowNumber}).";
                }
                $numbers[$numberKey] ??= $rowNumber;
            }

            if ($rowErrors) {
                foreach ($rowErrors as $message) {
                    $errors[] = ['row' => $rowNumber, 'message' => $message];
                }
                continue;
            }

            if ($type !== 'top_up') {
                $existing = $existingCategories->get($categoryKey);
                $categories[$categoryKey] ??= ['name' => $categoryName, 'count' => 0, 'amount' => 0.0, 'account_id' => $existing?->account_id ? (int) $existing->account_id : null, 'existing' => (bool) $existing, 'existing_account_id' => $existing?->account_id ? (int) $existing->account_id : null];
                $categories[$categoryKey]['count']++;
                $categories[$categoryKey]['amount'] = round($categories[$categoryKey]['amount'] + ($status === '1' ? $approvedAmount : $amount), 2);
                if ($codeAccountId && !$categories[$categoryKey]['existing_account_id']) {
                    if ($categories[$categoryKey]['account_id'] && $categories[$categoryKey]['account_id'] !== (int) $codeAccountId && ($categories[$categoryKey]['code_given'] ?? false)) {
                        $errors[] = ['row' => $rowNumber, 'message' => "category \"{$categoryName}\" has two different account codes in the sheet."];
                        continue;
                    }
                    $categories[$categoryKey]['account_id'] = (int) $codeAccountId;
                    $categories[$categoryKey]['code_given'] = true;
                }
            }

            $rows[] = ['row' => $rowNumber, 'type' => $type, 'number' => $number, 'date' => $date, 'person_id' => $personId, 'category' => $categoryKey,
                'amount' => round($amount, 2), 'status' => $status, 'approved_amount' => $status === '1' ? round($approvedAmount, 2) : null,
                'description' => Str::limit($value('description'), 2000, ''), 'rejection_reason' => $status === '2' ? Str::limit($value('rejection_reason'), 1000, '') : null];

            if ($type === 'top_up') {
                $totals['top_ups']++;
                $totals['money_in'] = round($totals['money_in'] + $amount, 2);
            } else {
                $totals[$type === 'request' ? 'requests' : 'reimbursements']++;
                $totals[['1' => 'approved', '0' => 'pending', '2' => 'rejected'][$status]]++;
                if ($status === '1') {
                    $totals['money_out'] = round($totals['money_out'] + $approvedAmount, 2);
                }
            }
        }
        $totals['balance'] = round($totals['money_in'] - $totals['money_out'], 2);
        foreach ($categories as &$category) {
            unset($category['code_given']);
        }
        unset($category);

        return ['rows' => $rows, 'errors' => $errors, 'totals' => $totals, 'categories' => $categories];
    }

    /** Creates the sheet's new categories and gives existing ones without an account their account. Returns lower name → id. */
    private function saveCategories(array $categories, array $accounts, int $tenantId, int $actorId): array
    {
        $ids = ['__created' => 0];
        foreach ($categories as $lower => $category) {
            $existing = PettyCashCategory::where('created_by', $tenantId)->whereRaw('LOWER(name) = ?', [$lower])->first();
            if ($existing) {
                if (!$existing->account_id) {
                    $existing->update(['account_id' => $accounts[$lower]]);
                }
                $ids[$lower] = (int) $existing->id;
                continue;
            }
            $ids[$lower] = (int) PettyCashCategory::create(['name' => $category['name'], 'account_id' => $accounts[$lower], 'creator_id' => $actorId, 'created_by' => $tenantId])->id;
            $ids['__created']++;
        }

        return $ids;
    }

    /**
     * Writes the rows. Money moves in date order (top-ups first on the same day): each top-up opens a fund and each
     * approved spend is taken from the fund in use, as the Petty Cash menu does. Pending and rejected rows hold no money.
     * Saved directly: the events that post journals are not dispatched.
     */
    private function write(array $rows, array $categoryIds, int $tenantId, int $actorId): array
    {
        usort($rows, fn (array $a, array $b) => [$a['date'], $a['type'] === 'top_up' ? 0 : 1, $a['row']] <=> [$b['date'], $b['type'] === 'top_up' ? 0 : 1, $b['row']]);
        $sequence = ['top_up' => 0, 'request' => 0, 'reimbursement' => 0];
        $number = function (array $row) use (&$sequence): string {
            $sequence[$row['type']]++;

            return $row['number'] !== '' ? $row['number'] : self::PREFIX[$row['type']].str_pad((string) $sequence[$row['type']], $row['type'] === 'top_up' ? 4 : 5, '0', STR_PAD_LEFT);
        };
        $counts = ['funds' => 0, 'requests' => 0, 'reimbursements' => 0, 'pending' => 0, 'rejected' => 0];
        $balance = 0.0;
        $fund = null;

        foreach ($rows as $row) {
            if ($row['type'] === 'top_up') {
                $fund = new PettyCash();
                $fund->forceFill([
                    'pettycash_number' => $number($row), 'date' => $row['date'], 'opening_balance' => $balance, 'added_amount' => $row['amount'],
                    'total_balance' => round($balance + $row['amount'], 2), 'total_expense' => 0, 'closing_balance' => round($balance + $row['amount'], 2),
                    'status' => 1, 'remarks' => $row['description'] ?: null, 'creator_id' => $actorId, 'created_by' => $tenantId,
                ])->save();
                $balance = round($balance + $row['amount'], 2);
                $counts['funds']++;
                continue;
            }

            $approved = $row['status'] === '1';
            if ($row['type'] === 'request') {
                $record = new PettyCashRequest();
                $record->forceFill([
                    'request_number' => $number($row), 'request_date' => $row['date'], 'user_id' => $row['person_id'], 'categorie_id' => $categoryIds[$row['category']],
                    'requested_amount' => $row['amount'], 'status' => $row['status'], 'remarks' => $row['description'] ?: null,
                    'approved_at' => $approved ? $row['date'] : null, 'approved_by' => null, 'approved_amount' => $row['approved_amount'],
                    'rejection_reason' => $row['rejection_reason'] ?: null, 'creator_id' => $actorId, 'created_by' => $tenantId,
                ])->save();
                $counts['requests']++;
            } else {
                $record = new PettyCashReimbursement();
                $record->forceFill([
                    'reimbursement_number' => $number($row), 'request_date' => $row['date'], 'user_id' => $row['person_id'], 'category_id' => $categoryIds[$row['category']],
                    'amount' => $row['amount'], 'status' => $row['status'], 'description' => $row['description'] ?: null,
                    'approved_date' => $approved ? $row['date'] : null, 'approved_by' => null, 'approved_amount' => $row['approved_amount'],
                    'rejection_reason' => $row['rejection_reason'] ?: null, 'creator_id' => $actorId, 'created_by' => $tenantId,
                ])->save();
                $counts['reimbursements']++;
            }
            if (!$approved) {
                $counts[$row['status'] === '0' ? 'pending' : 'rejected']++;
                continue;
            }

            // Approved spending before the first top-up (an opening balance in the old system) gets an empty opening fund.
            if (!$fund) {
                $fund = new PettyCash();
                $fund->forceFill([
                    'pettycash_number' => 'ZPC-OPENING', 'date' => $row['date'], 'opening_balance' => 0, 'added_amount' => 0, 'total_balance' => 0,
                    'total_expense' => 0, 'closing_balance' => 0, 'status' => 1, 'remarks' => 'Opening petty cash (spending before the first top-up)',
                    'creator_id' => $actorId, 'created_by' => $tenantId,
                ])->save();
                $counts['funds']++;
            }
            $expense = new PettyCashExpense();
            $expense->forceFill([
                'pettycash_id' => $fund->id,
                $row['type'] === 'request' ? 'request_id' : 'reimbursement_id' => $record->id,
                'type' => $row['type'] === 'request' ? 'pettycash' : 'reimbursement',
                'amount' => $row['approved_amount'], 'remarks' => $row['description'] ?: null, 'status' => 1,
                'approved_at' => $row['date'], 'approved_by' => null, 'creator_id' => $actorId, 'created_by' => $tenantId,
            ])->save();
            $fund->total_expense = round((float) $fund->total_expense + $row['approved_amount'], 2);
            $fund->closing_balance = round((float) $fund->closing_balance - $row['approved_amount'], 2);
            $fund->save();
            $balance = round($balance - $row['approved_amount'], 2);
        }

        return $counts + ['categories_created' => $categoryIds['__created']];
    }

    /** Users a row's person can be: the company's own users, by name or email. */
    private function people(int $tenantId): Collection
    {
        return User::where('created_by', $tenantId)->emp()->orderBy('name')->get(['id', 'name', 'email'])
            ->map(fn (User $user) => ['id' => (int) $user->id, 'name' => (string) $user->name, 'email' => (string) $user->email]);
    }

    /** Any active account of the company can be a category's account (the Petty Cash menu then allows it too). */
    private function categoryAccountOptions(int $tenantId): Collection
    {
        return ChartOfAccount::where('created_by', $tenantId)->where('is_active', true)->orderBy('account_code')->get(['id', 'account_code', 'account_name'])
            ->map(fn ($account) => ['id' => (int) $account->id, 'code' => (string) $account->account_code, 'name' => (string) $account->account_name]);
    }

    private function date(mixed $value): ?string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric(trim($value)) && !str_contains($value, '-'))) {
            $serial = (float) $value;

            return $serial > 20000 && $serial < 80000 ? \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($serial)->format('Y-m-d') : null;
        }
        $text = trim((string) $value);
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', $text, $match) && checkdate((int) $match[2], (int) $match[3], (int) $match[1])) {
            return sprintf('%04d-%02d-%02d', $match[1], $match[2], $match[3]);
        }

        return null; // Day/month order is ambiguous, so only YYYY-MM-DD or real Excel dates are accepted.
    }

    private function amount(string $value): ?float
    {
        $clean = str_replace([',', ' '], '', $value);

        return is_numeric($clean) ? round((float) $clean, 2) : null;
    }

    private function cell(mixed $value): string
    {
        if (is_float($value) && floor($value) === $value && abs($value) < PHP_INT_MAX) {
            return (string) (int) $value;
        }

        return trim((string) $value);
    }

    private function count(int $number, string $one, ?string $many = null): string
    {
        return $number.' '.($number === 1 ? $one : ($many ?? $one.'s'));
    }

    private function money(float $value): string
    {
        return number_format($value, 2);
    }
}
