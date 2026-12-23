<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Services\BankReconciliationService;

class CashReports
{
    public function __construct(private LedgerHelper $ledger, private PartyNames $parties, private BankReconciliationService $reconciliations, private SourceDocuments $sources)
    {
    }

    /** Book balance of every bank and cash account on a date, from posted journals. */
    public function cashPosition(array $filters): array
    {
        $balances = $this->ledger->balancesAsOf($filters['as_of_date']);
        $banks = DB::table('bank_accounts')
            ->where('created_by', creatorId())
            ->orderBy('account_name')
            ->get(['account_name', 'bank_name', 'account_number', 'account_type', 'is_active', 'gl_account_id', 'current_balance', 'creator_id']);

        $rows = [];
        $excluded = [];
        $linked = [];
        $total = 0.0;
        foreach ($banks as $bank) {
            $account = $bank->gl_account_id ? $this->ledger->account((int) $bank->gl_account_id) : null;
            $line = [
                'account' => $this->safeName($bank->account_name, $this->canSeeBank($bank)),
                'bank' => $this->safeName($bank->bank_name, $this->canSeeBank($bank)),
                'number' => $this->bankNumber($bank),
                'type' => $this->type($bank->account_type),
                'gl' => $account ? $this->safeName($account['label'], $this->canSeeBank($bank)) : __('Not linked to a GL account'),
                'balance' => $account ? round($balances[$account['id']] ?? 0, 2) : null,
                'register' => round((float) $bank->current_balance, 2),
            ];
            if (!$account || !$account['is_cash'] || isset($linked[$account['id']])) {
                // Not counted: no GL link, linked to a non-cash account (e.g. a payable or credit card),
                // or a second bank record on a GL account already counted.
                $line['type'] = $line['type'].' - '.(!$account ? __('no GL link') : (isset($linked[$account['id']]) ? __('GL already counted') : __('not a cash account')));
                $excluded[] = $line + ['level' => 1];
                continue;
            }
            $linked[$account['id']] = true;
            $total += $line['balance'];
            $rows[] = $line + ['_drill' => ['balance' => DrillDown::ledger([$account['id']], null, $filters['as_of_date'])]];
        }

        foreach ($this->ledger->accounts() as $id => $account) {
            if (!$account['is_cash'] || isset($linked[$id])) {
                continue;
            }
            $balance = round($balances[$id] ?? 0, 2);
            if (abs($balance) < 0.005) {
                continue;
            }
            $rows[] = [
                'account' => $this->safeName($account['name'], $this->canSeeAllBanks()),
                'bank' => '',
                'number' => '',
                'type' => __('Cash account (no bank record)'),
                'gl' => $this->safeName($account['label'], $this->canSeeAllBanks()),
                'balance' => $balance,
                'register' => null,
                '_drill' => ['balance' => DrillDown::ledger([$id], null, $filters['as_of_date'])],
            ];
            $linked[$id] = true;
            $total += $balance;
        }
        $counted = count($rows);
        $rows[] = ['account' => __('Total Available'), 'balance' => round($total, 2), '_style' => 'total',
            '_drill' => ['balance' => DrillDown::ledger(array_keys($linked), null, $filters['as_of_date'])]];
        if ($excluded) {
            $rows[] = ['account' => __('Bank records not counted as cash'), '_style' => 'section'];
            array_push($rows, ...$excluded);
        }

        return [
            'columns' => [
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'bank', 'label' => __('Bank'), 'type' => 'text'],
                ['key' => 'number', 'label' => __('Account #'), 'type' => 'text'],
                ['key' => 'type', 'label' => __('Type'), 'type' => 'text'],
                ['key' => 'gl', 'label' => __('GL Account'), 'type' => 'text'],
                ['key' => 'balance', 'label' => __('Book Balance'), 'type' => 'money'],
                ['key' => 'register', 'label' => __('Bank Register Today'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Total Cash and Bank'), 'value' => round($total, 2), 'type' => 'money'],
                ['label' => __('Cash Accounts'), 'value' => $counted, 'type' => 'number'],
                ['label' => __('Bank Records Not Counted'), 'value' => count($excluded), 'type' => 'number', 'warning' => count($excluded) > 0],
            ],
            'notes' => [
                __('Only asset accounts count as cash. Bank records linked to a payable, credit card or other non-cash account are listed separately.'),
                __('Book balance = posted journals up to the date. Bank register = the running balance kept on the bank account today; a difference means the two need checking.'),
                __('All amounts are in the company currency.'),
            ],
        ];
    }

    /** Requests, approvals, recorded spending and open advances per employee. */
    public function pettyCashByEmployee(array $filters): array
    {
        $requests = DB::table('petty_cash_requests as r')
            ->leftJoin(DB::raw('(SELECT request_id, SUM(amount) as spent FROM petty_cash_expenses WHERE status = 1 AND request_id IS NOT NULL GROUP BY request_id) e'), 'e.request_id', '=', 'r.id')
            ->where('r.created_by', creatorId())
            ->whereBetween(DB::raw('COALESCE(r.request_date, DATE(r.created_at))'), [$filters['from_date'], $filters['to_date']])
            ->groupBy('r.user_id')
            ->selectRaw("r.user_id,
                COUNT(*) as requests,
                SUM(CASE WHEN r.status = '0' THEN 1 ELSE 0 END) as pending_count,
                SUM(CASE WHEN r.status = '0' THEN r.requested_amount ELSE 0 END) as pending_amount,
                SUM(CASE WHEN r.status = '1' THEN COALESCE(r.approved_amount, r.requested_amount) ELSE 0 END) as approved,
                SUM(CASE WHEN r.status = '2' THEN r.requested_amount ELSE 0 END) as rejected,
                SUM(CASE WHEN r.status = '1' THEN COALESCE(e.spent, 0) ELSE 0 END) as spent")
            ->get()->keyBy('user_id');

        $reimbursements = DB::table('petty_cash_reimbursements')
            ->where('created_by', creatorId())
            ->where('status', '1')
            ->whereBetween(DB::raw('COALESCE(request_date, DATE(created_at))'), [$filters['from_date'], $filters['to_date']])
            ->groupBy('user_id')
            ->selectRaw('user_id, SUM(COALESCE(approved_amount, amount)) as amount')
            ->pluck('amount', 'user_id');

        $userIds = collect($requests->keys())->merge($reimbursements->keys())->unique()->all();
        $names = $this->parties->users($userIds);

        $rows = [];
        $sum = ['requests' => 0, 'pending_amount' => 0.0, 'approved' => 0.0, 'spent' => 0.0, 'open' => 0.0, 'reimbursed' => 0.0];
        foreach ($userIds as $userId) {
            $request = $requests[$userId] ?? null;
            $approved = (float) ($request->approved ?? 0);
            $spent = (float) ($request->spent ?? 0);
            $line = [
                // A request can be saved without an employee; it must still be in the total.
                'employee' => $userId ? $names[$userId] ?? __('User').' #'.$userId : __('No employee chosen'),
                'requests' => (int) ($request->requests ?? 0),
                'pending' => (int) ($request->pending_count ?? 0),
                'pending_amount' => round((float) ($request->pending_amount ?? 0), 2),
                'approved' => round($approved, 2),
                'spent' => round($spent, 2),
                'open' => round($approved - $spent, 2),
                'reimbursed' => round((float) ($reimbursements[$userId] ?? 0), 2),
            ];
            $rows[] = $line + ($userId ? ['_drill' => $this->pettyCashDrill($filters, (int) $userId)] : []);
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['approved'] <=> $a['approved']);
        $rows[] = ['employee' => __('Total')] + array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sum) + ['_style' => 'total', '_drill' => $this->pettyCashDrill($filters, null)];

        return [
            'columns' => [
                ['key' => 'employee', 'label' => __('Employee'), 'type' => 'text'],
                ['key' => 'requests', 'label' => __('Requests'), 'type' => 'number'],
                ['key' => 'pending', 'label' => __('Pending'), 'type' => 'number'],
                ['key' => 'pending_amount', 'label' => __('Pending Amount'), 'type' => 'money'],
                ['key' => 'approved', 'label' => __('Approved'), 'type' => 'money'],
                ['key' => 'spent', 'label' => __('Spending Recorded'), 'type' => 'money'],
                ['key' => 'open', 'label' => __('Open Advance'), 'type' => 'money'],
                ['key' => 'reimbursed', 'label' => __('Reimbursed'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Approved'), 'value' => round($sum['approved'], 2), 'type' => 'money'],
                ['label' => __('Open Advances'), 'value' => round($sum['open'], 2), 'type' => 'money'],
                ['label' => __('Waiting for Approval'), 'value' => round($sum['pending_amount'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Open advance = approved requests minus the spending recorded against them.')],
        ];
    }

    /**
     * The last bank statement against the books, per cash account, with every item the bank has not
     * shown yet and how old it is.
     */
    public function bankReconciliation(array $filters): array
    {
        $asOf = $filters['as_of_date'];
        $asOfDate = Carbon::parse($asOf);
        $rows = [];
        $reconciled = 0;
        $missing = 0;
        $openCount = 0;
        $differences = 0.0;

        foreach ($this->reconciliations->accounts() as $account) {
            $id = $account['id'];
            // The bank record names carry the number too; masked like the GL name (the label is masked by the ledger).
            $banks = app(BankNameMask::class)->text(implode(', ', $account['banks']), app(BankNameMask::class)->canSeeGl((int) $id));
            $rows[] = ['item' => $account['label'].' ('.$banks.')', '_style' => 'section'];
            $last = $this->reconciliations->latest($id, $asOf);
            if (!$last) {
                $missing++;
                $rows[] = ['item' => __('Not reconciled'), 'status' => __('No completed reconciliation up to this date'), 'level' => 1, '_style' => 'warning'];
                $rows[] = ['item' => __('Book balance'), 'date' => $asOf, 'amount' => $this->reconciliations->bookBalance($id, $asOf), 'level' => 1,
                    '_drill' => ['amount' => DrillDown::ledger([$id], null, $asOf)]];
                continue;
            }

            $reconciled++;
            $statementDate = $last->statement_date->toDateString();
            $book = $this->reconciliations->bookBalance($id, $statementDate);
            $open = $this->reconciliations->openItems($id, $last->start_date->toDateString(), $statementDate, $statementDate);
            $deposits = round($open->where('amount', '>', 0)->sum('amount'), 2);
            $withdrawals = round($open->where('amount', '<', 0)->sum('amount'), 2);
            $difference = round((float) $last->statement_balance - ($book - $deposits - $withdrawals), 2);
            $differences += abs($difference);

            $rows[] = ['item' => __('Balance on the bank statement'), 'date' => $statementDate, 'amount' => round((float) $last->statement_balance, 2), 'level' => 1];
            $rows[] = ['item' => __('Add deposits not on the statement yet'), 'amount' => $deposits, 'level' => 1];
            $rows[] = ['item' => __('Less withdrawals not on the statement yet'), 'amount' => $withdrawals, 'level' => 1];
            $rows[] = ['item' => __('Adjusted bank balance'), 'amount' => round((float) $last->statement_balance + $deposits + $withdrawals, 2), 'level' => 1, '_style' => 'subtotal'];
            $rows[] = ['item' => __('Book balance'), 'date' => $statementDate, 'amount' => $book, 'level' => 1,
                '_drill' => ['amount' => DrillDown::ledger([$id], null, $statementDate)]];
            $rows[] = ['item' => __('Difference'), 'amount' => $difference, 'status' => $last->difference_reason ?? '', 'level' => 1,
                '_style' => abs($difference) >= 0.01 ? 'warning' : 'subtotal'];
            if (abs($book - (float) $last->book_balance) >= 0.01) {
                $rows[] = ['item' => __('The books changed after this reconciliation was completed'), 'amount' => round($book - (float) $last->book_balance, 2), 'level' => 1, '_style' => 'warning'];
            }

            $later = $statementDate < $asOf
                ? $this->reconciliations->openItems($id, $last->statement_date->copy()->addDay()->toDateString(), $asOf, $statementDate)
                : collect();
            $sources = $this->sources->forJournals($open->concat($later)->map(fn ($item) => (object) (['id' => (int) $item->journal_entry_id] + (array) $item)));
            foreach ([[__('Not on the statement yet'), $open], [__('Recorded after the statement date'), $later]] as [$label, $items]) {
                if ($items->isEmpty()) {
                    continue;
                }
                $openCount += $items->count();
                $rows[] = ['item' => $label, 'level' => 1, '_style' => 'label'];
                foreach ($items as $item) {
                    $rows[] = [
                        'item' => $item->description,
                        'date' => $item->journal_date,
                        'number' => $item->journal_number,
                        'days' => (int) Carbon::parse($item->journal_date)->diffInDays($asOfDate),
                        'status' => $item->amount > 0 ? __('Money in') : __('Money out'),
                        'amount' => $item->amount,
                        'level' => 2,
                        '_link' => ['number' => $sources[(int) $item->journal_entry_id]['url'] ?? null],
                    ];
                }
            }
        }

        return [
            'columns' => [
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'date', 'label' => __('Date'), 'type' => 'date'],
                ['key' => 'number', 'label' => __('Journal #'), 'type' => 'text'],
                ['key' => 'days', 'label' => __('Age (days)'), 'type' => 'number'],
                ['key' => 'status', 'label' => __('Details'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Accounts Reconciled'), 'value' => $reconciled, 'type' => 'number'],
                ['label' => __('Accounts Not Reconciled'), 'value' => $missing, 'type' => 'number', 'warning' => $missing > 0],
                ['label' => __('Unreconciled Items'), 'value' => $openCount, 'type' => 'number'],
                ['label' => __('Total Difference'), 'value' => round($differences, 2), 'type' => 'money', 'warning' => $differences >= 0.01],
            ],
            'notes' => [
                __('Reconcile a statement in Accounting > Banking > Bank Reconciliation.'),
                __('Age = days from the journal date to the chosen date. Money in is plus, money out is minus.'),
                __('Lines dated before the first reconciliation start date count as already cleared.'),
            ],
        ];
    }

    /** Petty cash requests behind each amount of an employee's line (null = every employee). */
    private function pettyCashDrill(array $filters, ?int $userId): array
    {
        $base = ['from' => $filters['from_date'], 'to' => $filters['to_date']] + ($userId ? ['party' => $userId] : []);

        return [
            'pending_amount' => DrillDown::documents('petty_cash_requests', $base + ['measure' => 'pending']),
            'approved' => DrillDown::documents('petty_cash_requests', $base + ['measure' => 'approved']),
            'spent' => DrillDown::documents('petty_cash_requests', $base + ['measure' => 'spent']),
            'open' => DrillDown::documents('petty_cash_requests', $base + ['measure' => 'open']),
            'reimbursed' => DrillDown::documents('petty_cash_reimbursements', $base),
        ];
    }

    private function type($value): string
    {
        $map = ['0' => 'Checking', '1' => 'Savings', '2' => 'Credit', '3' => 'Loan'];

        return __($map[(string) $value] ?? ucfirst((string) $value));
    }

    /**
     * The finance-report right alone does not show bank account numbers. The full number is shown only to a user
     * who may already see that bank account on the Bank Accounts page (same any/own scope); everyone else sees
     * the last four characters. Masked here so the screen, print and Excel get the same value.
     */
    private function bankNumber(object $bank): string
    {
        $number = (string) ($bank->account_number ?? '');
        if ($number === '' || $this->canSeeBank($bank)) {
            return $number;
        }

        return mb_strlen($number) > 4 ? '•••• '.mb_substr($number, -4) : '••••';
    }

    /** Same scope as the Bank Accounts page: every bank account of the company, or the ones this user created. */
    private function canSeeBank(object $bank): bool
    {
        $user = auth()->user();

        return $user && $user->can('manage-bank-accounts') && ($user->can('manage-any-bank-accounts')
            || ($user->can('manage-own-bank-accounts') && (int) $bank->creator_id === (int) $user->id));
    }

    /** A cash GL account with no bank record is not owned by anyone, so only the any-scope shows it in full. */
    private function canSeeAllBanks(): bool
    {
        $user = auth()->user();

        return $user && $user->can('manage-bank-accounts') && $user->can('manage-any-bank-accounts');
    }

    /**
     * Account and bank names often carry the account number (for example "1010 - Bank - 0123456789012"). For a
     * user who may not see the bank account, every run of 6 or more digits keeps only its last four. Account
     * codes (4 digits) stay as they are.
     */
    private function safeName(?string $name, bool $full): string
    {
        $name = (string) $name;
        if ($full) {
            return $name;
        }

        return (string) preg_replace_callback('/\d{6,}/', fn ($m) => '••••'.substr($m[0], -4), $name);
    }
}
