<?php

namespace Workdo\DoubleEntry\Services;

use Illuminate\Support\Facades\DB;

class ProfitLossService
{
    public function generateProfitLoss($fromDate, $toDate, mixed $costCentre = null)
    {
        if ($filter = \Workdo\Account\Services\CostCentres::filter($costCentre)) {
            return $this->filtered($fromDate, $toDate, $filter);
        }
        // Same account grouping as the finance income statement (account category and type), not a
        // 4000-5999 code range: companies with Zoho-style long codes were mostly left out.
        return $this->filtered($fromDate, $toDate, null);
    }

    private function filtered(string $fromDate, string $toDate, ?\Workdo\Account\Services\CostCentreFilter $filter): array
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
        $filter?->apply($query, 'i');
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

        if ($filter === null) {
            $postedJournals = DB::table('journal_entries as j')
                ->where('j.created_by', creatorId())->where('j.status', 'posted')
                ->whereBetween('j.journal_date', [$fromDate, $toDate])
                ->whereExists(fn ($q) => $q->from('journal_entry_items as i')->whereColumn('i.journal_entry_id', 'j.id')
                    ->whereIn('i.account_id', array_keys($accounts) ?: [0]))
                ->count();

            return [
                'revenue' => $revenue, 'expenses' => $expenses,
                'total_revenue' => round($totalRevenue, 2), 'total_expenses' => round($totalExpenses, 2),
                'net_profit' => round($totalRevenue - $totalExpenses, 2),
                'from_date' => $fromDate, 'to_date' => $toDate,
                'diagnostics' => ['income_statement_accounts' => count($accounts), 'posted_journals' => $postedJournals,
                    'has_accounts' => count($accounts) > 0, 'has_period_journals' => $postedJournals > 0],
            ];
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
