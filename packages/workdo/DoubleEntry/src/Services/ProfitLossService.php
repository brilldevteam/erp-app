<?php

namespace Workdo\DoubleEntry\Services;

use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Illuminate\Support\Facades\DB;

class ProfitLossService
{
    public function generateProfitLoss($fromDate, $toDate, mixed $costCentre = null)
    {
        if ($filter = \Workdo\Account\Services\CostCentres::filter($costCentre)) {
            return $this->filtered($fromDate, $toDate, $filter);
        }
        $accounts = DB::select("
            SELECT
                coa.id,
                coa.account_code,
                coa.account_name,
                coa.normal_balance,
                CASE
                    WHEN coa.normal_balance = 'debit' THEN
                        COALESCE(coa.opening_balance, 0) +
                        COALESCE(SUM(CASE WHEN (ob.effective_date IS NULL OR je.journal_date >= ob.effective_date) AND je.journal_date >= ? AND je.journal_date <= ? AND je.status = 'posted' THEN jei.debit_amount ELSE 0 END), 0) -
                        COALESCE(SUM(CASE WHEN (ob.effective_date IS NULL OR je.journal_date >= ob.effective_date) AND je.journal_date >= ? AND je.journal_date <= ? AND je.status = 'posted' THEN jei.credit_amount ELSE 0 END), 0)
                    ELSE
                        COALESCE(coa.opening_balance, 0) +
                        COALESCE(SUM(CASE WHEN (ob.effective_date IS NULL OR je.journal_date >= ob.effective_date) AND je.journal_date >= ? AND je.journal_date <= ? AND je.status = 'posted' THEN jei.credit_amount ELSE 0 END), 0) -
                        COALESCE(SUM(CASE WHEN (ob.effective_date IS NULL OR je.journal_date >= ob.effective_date) AND je.journal_date >= ? AND je.journal_date <= ? AND je.status = 'posted' THEN jei.debit_amount ELSE 0 END), 0)
                END as balance
            FROM chart_of_accounts coa
            LEFT JOIN opening_balances ob ON coa.id = ob.account_id
                AND ob.created_by = coa.created_by
                AND ob.id = (SELECT MAX(id) FROM opening_balances WHERE account_id = coa.id AND created_by = coa.created_by)
            LEFT JOIN journal_entry_items jei ON coa.id = jei.account_id
            LEFT JOIN journal_entries je ON jei.journal_entry_id = je.id
            WHERE coa.account_code >= '4000' AND coa.account_code <= '5999'
              AND " . ChartOfAccount::reportableSql('coa') . "
              AND coa.created_by = ?
            GROUP BY coa.id, coa.account_code, coa.account_name, coa.normal_balance, coa.opening_balance, ob.effective_date
        ", [$fromDate, $toDate, $fromDate, $toDate, $fromDate, $toDate, $fromDate, $toDate, creatorId()]);

        $revenue = [];
        $expenses = [];
        $totalRevenue = 0;
        $totalExpenses = 0;

        foreach($accounts as $account) {
            if (abs($account->balance) > 0.01) {
                $code = intval($account->account_code);
                if ($code >= 4000 && $code <= 4999) {
                    $revenue[] = $account;
                    $totalRevenue += $account->balance;
                } elseif ($code >= 5000 && $code <= 5999) {
                    $expenses[] = $account;
                    $totalExpenses += $account->balance;
                }
            }
        }

        $netProfit = $totalRevenue - $totalExpenses;
        $incomeStatementAccounts = ChartOfAccount::reportable()
            ->where('created_by', creatorId())
            ->whereBetween('account_code', ['4000', '5999'])
            ->count();
        $postedJournals = JournalEntry::where('status', 'posted')
            ->where('created_by', creatorId())
            ->whereBetween('journal_date', [$fromDate, $toDate])
            ->whereHas('items.account', function ($query) {
                $query->whereBetween('account_code', ['4000', '5999']);
            })
            ->count();

        return [
            'revenue' => $revenue,
            'expenses' => $expenses,
            'total_revenue' => $totalRevenue,
            'total_expenses' => $totalExpenses,
            'net_profit' => $netProfit,
            'from_date' => $fromDate,
            'to_date' => $toDate,
            'diagnostics' => [
                'income_statement_accounts' => $incomeStatementAccounts,
                'posted_journals' => $postedJournals,
                'has_accounts' => $incomeStatementAccounts > 0,
                'has_period_journals' => $postedJournals > 0,
            ],
        ];
    }

    private function filtered(string $fromDate, string $toDate, \Workdo\Account\Services\CostCentreFilter $filter): array
    {
        $ledger = app(\Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper::class);
        $accounts = array_filter($ledger->accounts(), fn ($account) => $ledger->incomeGroup($account) !== null);
        $query = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$fromDate, $toDate])
            ->whereIn('i.account_id', array_keys($accounts) ?: [0])
            ->groupBy('i.account_id')
            ->selectRaw('i.account_id, SUM(i.debit_amount) - SUM(i.credit_amount) as net');
        $filter->apply($query, 'i');
        $movements = $query->pluck('net', 'i.account_id');
        $revenue = $expenses = [];
        $totalRevenue = $totalExpenses = 0.0;
        foreach ($accounts as $id => $account) {
            $amount = (float) ($movements[$id] ?? 0);
            if (abs($amount) < 0.01) {
                continue;
            }
            $row = (object) ['id' => $id, 'account_code' => $account['code'], 'account_name' => $account['name'],
                'balance' => round($account['category'] === 'revenue' ? -$amount : $amount, 2)];
            if ($account['category'] === 'revenue') {
                $revenue[] = $row;
                $totalRevenue += $row->balance;
            } else {
                $expenses[] = $row;
                $totalExpenses += $row->balance;
            }
        }

        return [
            'revenue' => $revenue, 'expenses' => $expenses,
            'total_revenue' => round($totalRevenue, 2), 'total_expenses' => round($totalExpenses, 2),
            'net_profit' => round($totalRevenue - $totalExpenses, 2),
            'from_date' => $fromDate, 'to_date' => $toDate, 'cost_centre' => $filter->value(),
            'notes' => [__('Filtered by cost centre. Opening balances and balance sheet accounts are left out. Other-module postings may be Not assigned.')],
            'diagnostics' => ['income_statement_accounts' => count($accounts), 'posted_journals' => 0,
                'has_accounts' => count($accounts) > 0, 'has_period_journals' => $movements->isNotEmpty()],
        ];
    }
}
