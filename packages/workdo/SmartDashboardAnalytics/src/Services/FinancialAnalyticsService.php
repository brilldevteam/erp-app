<?php

namespace Workdo\SmartDashboardAnalytics\Services;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FinancialAnalyticsService
{
    private const SORTS = [
        'date' => 'je.journal_date',
        'journal_number' => 'je.journal_number',
        'reference_type' => 'reference_type',
        'description' => 'je.description',
        'status' => 'je.status',
    ];

    private int $company;

    public function __construct()
    {
        $this->company = (int) creatorId();
    }

    public function getFinancialData(): array
    {
        $months = CompanyFigures::months($this->company);
        $current = CompanyFigures::month($this->company, now());
        $previous = CompanyFigures::month($this->company, now()->subMonthNoOverflow());

        return [
            'revenue_analysis' => [
                'kpi' => [
                    'total_revenue' => $current->income,
                    'revenue_growth' => CompanyFigures::growth($current->income, $previous->income),
                    'avg_daily_revenue' => round($current->income / now()->day, 2),
                ],
                'by_source' => $this->bySource(CompanyFigures::INCOME)
                    ->map(fn ($amount, $source) => ['reference_type' => $source, 'revenue_amount' => $amount])->values(),
                'trend' => $months->map(fn ($month) => ['month' => $month['month'], 'total' => $month['revenue']]),
                'transactions' => $this->getRevenueTransactions(),
            ],
            'expense_analysis' => [
                'kpi' => [
                    'total_expenses' => $current->expenses,
                    'expense_growth' => CompanyFigures::growth($current->expenses, $previous->expenses),
                    'avg_daily_expense' => round($current->expenses / now()->day, 2),
                ],
                'by_category' => $this->thisMonth()
                    ->selectRaw('coa.account_name as expense_category, SUM(' . CompanyFigures::EXPENSE . ') as total_expense')
                    ->groupBy('coa.id', 'coa.account_name')->having('total_expense', '!=', 0)->orderByDesc('total_expense')->get(),
                'trend' => $months->map(fn ($month) => ['month' => $month['month'], 'total' => $month['expense']]),
                'transactions' => $this->getExpenseTransactions(),
            ],
            'profitability' => $this->getProfitability($current, $months),
            'cash_flow' => $this->getCashFlow(),
            'journal_entries' => $this->getJournalEntries(),
        ];
    }

    private function thisMonth()
    {
        return CompanyFigures::ledger($this->company)
            ->whereBetween('je.journal_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()]);
    }

    /** This month's amount per kind of transaction. */
    private function bySource(string $amount): Collection
    {
        return $this->thisMonth()
            ->selectRaw(CompanyFigures::SOURCE . " as source, SUM({$amount}) as amount")
            ->groupBy('source')->having('amount', '!=', 0)
            ->pluck('amount', 'source')
            ->map(fn ($value) => round((float) $value, 2));
    }

    private function getProfitability(object $current, Collection $months): array
    {
        $income = $this->bySource(CompanyFigures::INCOME);
        $expenses = $this->bySource(CompanyFigures::EXPENSE);

        return [
            'summary' => [
                'gross_revenue' => $current->income,
                'total_expenses' => $current->expenses,
                'net_profit' => $current->profit,
                'profit_margin' => $current->margin,
            ],
            'trend' => $months,
            'by_transaction_type' => $income->keys()->merge($expenses->keys())->unique()->values()->map(function ($source) use ($income, $expenses) {
                $revenue = $income[$source] ?? 0;
                $cost = $expenses[$source] ?? 0;

                return [
                    'transaction_type' => $source,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'profit' => round($revenue - $cost, 2),
                    'margin' => $revenue > 0 ? round(($revenue - $cost) / $revenue * 100, 2) : 0,
                ];
            }),
            'waterfall' => [
                ['label' => __('Revenue'), 'value' => $current->income, 'type' => 'positive'],
                ['label' => __('Expenses'), 'value' => $current->expenses, 'type' => 'negative'],
                ['label' => __('Net Profit'), 'value' => $current->profit, 'type' => $current->profit >= 0 ? 'positive' : 'negative'],
            ],
            'by_account' => $this->thisMonth()
                ->selectRaw("coa.account_name, coa.account_code, IF(coa.account_code < '5000', 'revenue', 'expenses') as account_type, SUM(" . CompanyFigures::INCOME . ' + ' . CompanyFigures::EXPENSE . ') as amount')
                ->groupBy('coa.id', 'coa.account_name', 'coa.account_code')
                ->orderBy('coa.account_code')
                ->get()
                ->map(fn ($row) => ['amount' => (float) $row->amount] + (array) $row),
            'by_month' => $months,
        ];
    }

    private function getCashFlow(): array
    {
        $today = now()->toDateString();
        $until = now()->addDays(90)->toDateString();

        // Expected money: unpaid invoices come in and unpaid bills go out on their due date; overdue ones count today.
        $expected = fn (string $table) => CompanyFigures::open($table, $this->company)
            ->where(fn ($query) => $query->whereNull('due_date')->orWhere('due_date', '<=', $until))
            ->selectRaw("GREATEST(COALESCE(due_date, '{$today}'), '{$today}') as day, SUM(" . CompanyFigures::base($table, 'balance_amount') . ') as amount')
            ->groupBy('day')->pluck('amount', 'day');
        $in = $expected('sales_invoices');
        $out = $expected('purchase_invoices');

        return [
            'kpi' => [
                'cash_balance' => CompanyFigures::cash($this->company),
                'accounts_receivable' => CompanyFigures::total(CompanyFigures::open('sales_invoices', $this->company), 'sales_invoices', 'balance_amount'),
                'accounts_payable' => CompanyFigures::total(CompanyFigures::open('purchase_invoices', $this->company), 'purchase_invoices', 'balance_amount'),
            ],
            'forecast' => $in->keys()->merge($out->keys())->unique()->sort()->values()->map(fn ($day) => [
                'journal_date' => $day,
                'net_cash_flow' => round((float) ($in[$day] ?? 0) - (float) ($out[$day] ?? 0), 2),
            ]),
            'ar_aging' => $this->receivables(),
            'ap_aging' => CompanyFigures::open('purchase_invoices', $this->company)
                ->leftJoin('users', 'purchase_invoices.vendor_id', '=', 'users.id')
                ->select('purchase_invoices.id', 'purchase_invoices.vendor_id', 'users.name as vendor', 'purchase_invoices.invoice_number', 'purchase_invoices.due_date', 'purchase_invoices.status')
                ->selectRaw(CompanyFigures::base('purchase_invoices', 'balance_amount') . ' as amount, COALESCE(DATEDIFF(purchase_invoices.due_date, CURDATE()), 0) as days_until_due')
                ->orderBy('days_until_due')
                ->limit(CompanyFigures::LIST_LIMIT)
                ->get(),
        ];
    }

    /** Customers who still owe money; the age follows their oldest unpaid invoice. */
    private function receivables(): Collection
    {
        $base = fn (string $column) => CompanyFigures::base('si', $column);
        $open = "si.status IN ('posted', 'partial', 'overdue') AND si.balance_amount > 0";

        $customers = DB::table('sales_invoices as si')
            ->join('users as u', 'u.id', '=', 'si.customer_id')
            ->where('si.created_by', $this->company)
            ->whereIn('si.status', CompanyFigures::ISSUED)
            ->groupBy('u.id', 'u.name', 'u.email')
            ->select('u.id', 'u.name', 'u.email')
            ->selectRaw('SUM(' . $base('total_amount') . ') as invoiced, SUM(' . $base('paid_amount') . ') as paid')
            ->selectRaw("SUM(CASE WHEN {$open} THEN " . $base('balance_amount') . ' ELSE 0 END) as balance')
            ->selectRaw("MIN(CASE WHEN {$open} THEN si.due_date END) as due_date, MAX(si.status = 'partial') as has_partial")
            ->having('balance', '>', 0)
            ->orderByDesc('balance')
            ->get();

        $credits = DB::table('credit_notes')
            ->where('created_by', $this->company)
            ->whereIn('customer_id', $customers->pluck('id'))
            ->whereIn('status', ['approved', 'partial', 'applied'])
            ->groupBy('customer_id')
            ->selectRaw('customer_id, SUM(' . CompanyFigures::base('credit_notes', 'total_amount') . ') as total')
            ->pluck('total', 'customer_id');

        return $customers->map(function ($customer) use ($credits) {
            $returns = (float) ($credits[$customer->id] ?? 0);

            return [
                'customer_id' => $customer->id,
                'customer' => $customer->name,
                'customer_email' => $customer->email,
                'total_invoiced' => (float) $customer->invoiced,
                'total_returns' => $returns,
                'net_invoiced' => (float) $customer->invoiced - $returns,
                'total_paid' => (float) $customer->paid,
                'balance' => (float) $customer->balance,
                'due_date' => $customer->due_date ?? now()->toDateString(),
                'days_overdue' => $customer->due_date ? max(0, (int) Carbon::parse($customer->due_date)->startOfDay()->diffInDays(now()->startOfDay(), false)) : 0,
                'status' => $customer->has_partial ? 'partial' : 'outstanding',
            ];
        });
    }

    private function filters(?Request $request): array
    {
        return $request ? $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'reference_type' => 'nullable|string|max:100',
            'entry_type' => 'nullable|string|max:50',
            'expense_category' => 'nullable|string|max:255',
            'status' => 'nullable|string|max:50',
            'sort' => 'nullable|string|max:50',
            'direction' => 'nullable|in:asc,desc',
        ]) : [];
    }

    private function applyFilters($query, array $filters, array $sorts): void
    {
        $value = fn (string $key) => ($filters[$key] ?? 'all') === 'all' ? null : $filters[$key];

        $query->when($value('date_from'), fn ($q, $date) => $q->whereDate('je.journal_date', '>=', $date))
            ->when($value('date_to'), fn ($q, $date) => $q->whereDate('je.journal_date', '<=', $date))
            ->when($value('reference_type'), fn ($q, $type) => $q->whereRaw(CompanyFigures::SOURCE . ' = ?', [$type]))
            ->when($value('entry_type'), fn ($q, $type) => $q->where('je.entry_type', $type))
            ->when($value('expense_category'), fn ($q, $name) => $q->where('coa.account_name', $name))
            ->when($value('status'), fn ($q, $status) => $q->where('je.status', $status))
            ->orderBy($sorts[$filters['sort'] ?? 'date'] ?? 'je.journal_date', ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc')
            ->orderByDesc('je.id')
            ->limit(CompanyFigures::LIST_LIMIT);
    }

    public function getRevenueTransactions(?Request $request = null): array
    {
        $query = CompanyFigures::ledger($this->company)
            ->where('coa.account_code', '<', '5000')
            ->select('je.id', 'je.journal_number', 'je.journal_date as date', 'je.description', 'je.status')
            ->selectRaw(CompanyFigures::SOURCE . ' as reference_type, SUM(' . CompanyFigures::INCOME . ') as amount, GROUP_CONCAT(DISTINCT coa.account_name SEPARATOR ", ") as account_name')
            ->groupBy('je.id', 'je.journal_number', 'je.journal_date', 'je.entry_type', 'je.reference_type', 'je.description', 'je.status');
        $this->applyFilters($query, array_diff_key($this->filters($request), ['expense_category' => 1]), self::SORTS + ['amount' => 'amount', 'account_name' => 'account_name']);

        return ['data' => $query->get()];
    }

    public function getExpenseTransactions(?Request $request = null): array
    {
        $query = CompanyFigures::ledger($this->company)
            ->where('coa.account_code', '>=', '5000')
            ->select('je.id', 'je.journal_number', 'je.journal_date as date', 'je.description', 'je.status', 'coa.account_name as expense_account')
            ->selectRaw(CompanyFigures::SOURCE . ' as reference_type, SUM(' . CompanyFigures::EXPENSE . ') as amount')
            ->groupBy('je.id', 'je.journal_number', 'je.journal_date', 'je.entry_type', 'je.reference_type', 'je.description', 'je.status', 'coa.id', 'coa.account_name');
        $this->applyFilters($query, $this->filters($request), self::SORTS + ['amount' => 'amount', 'expense_account' => 'expense_account']);

        return ['data' => $query->get()];
    }

    public function getJournalEntries(?Request $request = null): array
    {
        $query = DB::table('journal_entries as je')
            ->where('je.created_by', $this->company)
            ->select('je.id', 'je.journal_number', 'je.journal_date as date', 'je.entry_type', 'je.reference_id', 'je.description', 'je.total_debit as debit', 'je.total_credit as credit', 'je.status')
            ->selectRaw(CompanyFigures::SOURCE . ' as reference_type');
        $this->applyFilters($query, array_diff_key($this->filters($request), ['expense_category' => 1]), self::SORTS + ['debit' => 'je.total_debit', 'credit' => 'je.total_credit']);
        $entries = $query->get();

        $items = DB::table('journal_entry_items as jei')
            ->join('chart_of_accounts as coa', 'jei.account_id', '=', 'coa.id')
            ->whereIntegerInRaw('jei.journal_entry_id', $entries->pluck('id'))
            ->get(['jei.journal_entry_id', 'coa.account_name', 'coa.account_code', 'jei.debit_amount', 'jei.credit_amount'])
            ->groupBy('journal_entry_id');

        return ['data' => $entries->each(fn ($entry) => $entry->items = $items->get($entry->id, collect())->values())];
    }
}
