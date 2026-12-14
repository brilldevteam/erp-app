<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;

class CashReports
{
    public function __construct(private LedgerHelper $ledger, private PartyNames $parties)
    {
    }

    /** Book balance of every bank and cash account on a date, from posted journals. */
    public function cashPosition(array $filters): array
    {
        $balances = $this->ledger->balancesAsOf($filters['as_of_date']);
        $banks = DB::table('bank_accounts')
            ->where('created_by', creatorId())
            ->orderBy('account_name')
            ->get(['account_name', 'bank_name', 'account_number', 'account_type', 'is_active', 'gl_account_id', 'current_balance']);

        $rows = [];
        $excluded = [];
        $linked = [];
        $total = 0.0;
        foreach ($banks as $bank) {
            $account = $bank->gl_account_id ? $this->ledger->account((int) $bank->gl_account_id) : null;
            $line = [
                'account' => $bank->account_name,
                'bank' => $bank->bank_name,
                'number' => $bank->account_number,
                'type' => $this->type($bank->account_type),
                'gl' => $account['label'] ?? __('Not linked to a GL account'),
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
            $rows[] = $line;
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
                'account' => $account['name'],
                'bank' => '',
                'number' => '',
                'type' => __('Cash account (no bank record)'),
                'gl' => $account['label'],
                'balance' => $balance,
                'register' => null,
            ];
            $total += $balance;
        }
        $counted = count($rows);
        $rows[] = ['account' => __('Total Available'), 'balance' => round($total, 2), '_style' => 'total'];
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

        $userIds = collect($requests->keys())->merge($reimbursements->keys())->filter()->unique()->all();
        $names = $this->parties->users($userIds);

        $rows = [];
        $sum = ['requests' => 0, 'pending_amount' => 0.0, 'approved' => 0.0, 'spent' => 0.0, 'open' => 0.0, 'reimbursed' => 0.0];
        foreach ($userIds as $userId) {
            $request = $requests[$userId] ?? null;
            $approved = (float) ($request->approved ?? 0);
            $spent = (float) ($request->spent ?? 0);
            $line = [
                'employee' => $names[$userId] ?? __('User').' #'.$userId,
                'requests' => (int) ($request->requests ?? 0),
                'pending' => (int) ($request->pending_count ?? 0),
                'pending_amount' => round((float) ($request->pending_amount ?? 0), 2),
                'approved' => round($approved, 2),
                'spent' => round($spent, 2),
                'open' => round($approved - $spent, 2),
                'reimbursed' => round((float) ($reimbursements[$userId] ?? 0), 2),
            ];
            $rows[] = $line;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }
        usort($rows, fn ($a, $b) => $b['approved'] <=> $a['approved']);
        $rows[] = ['employee' => __('Total')] + array_map(fn ($v) => is_float($v) ? round($v, 2) : $v, $sum) + ['_style' => 'total'];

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

    private function type($value): string
    {
        $map = ['0' => 'Checking', '1' => 'Savings', '2' => 'Credit', '3' => 'Loan'];

        return __($map[(string) $value] ?? ucfirst((string) $value));
    }
}
