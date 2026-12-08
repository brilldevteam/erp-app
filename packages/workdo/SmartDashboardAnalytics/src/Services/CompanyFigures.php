<?php

namespace Workdo\SmartDashboardAnalytics\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\TrialBalanceService;

/**
 * The money figures shared by all Smart Dashboard pages, so every page shows the same numbers
 * as the Profit & Loss report: income accounts 4000-4999, expense accounts 5000-5999, posted journals only.
 */
class CompanyFigures
{
    public const INCOME = "CASE WHEN coa.account_code BETWEEN '4000' AND '4999' THEN jei.credit_amount - jei.debit_amount ELSE 0 END";
    public const EXPENSE = "CASE WHEN coa.account_code BETWEEN '5000' AND '5999' THEN jei.debit_amount - jei.credit_amount ELSE 0 END";

    // Manual and imported journals keep free text in reference_type.
    public const SOURCE = "CASE WHEN je.entry_type = 'manual' THEN 'manual_journal' ELSE je.reference_type END";

    // Documents that still have something to pay. "Overdue" is decided by the due date.
    public const OPEN = ['posted', 'partial', 'overdue'];
    public const ISSUED = ['posted', 'partial', 'paid', 'overdue'];

    // The longest list sent to the browser in one go.
    public const LIST_LIMIT = 1000;

    /** SQL of an amount in the company's own currency. */
    public static function base(string $table, string $column): string
    {
        return "({$table}.{$column} * COALESCE(NULLIF({$table}.exchange_rate, 0), 1))";
    }

    /** Lines of posted journals on income and expense accounts. */
    public static function ledger(int $company): Builder
    {
        return DB::table('journal_entry_items as jei')
            ->join('journal_entries as je', 'je.id', '=', 'jei.journal_entry_id')
            ->join('chart_of_accounts as coa', 'coa.id', '=', 'jei.account_id')
            ->where('je.created_by', $company)
            ->where('coa.created_by', $company)
            ->where('je.status', 'posted')
            ->where('coa.is_active', 1)
            ->whereBetween('coa.account_code', ['4000', '5999']);
    }

    /** Income, expenses and profit of one month. */
    public static function month(int $company, $month): object
    {
        $row = self::ledger($company)
            ->whereBetween('je.journal_date', [$month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString()])
            ->selectRaw('SUM(' . self::INCOME . ') as income, SUM(' . self::EXPENSE . ') as expenses')
            ->first();

        $income = round((float) ($row->income ?? 0), 2);
        $expenses = round((float) ($row->expenses ?? 0), 2);

        return (object) [
            'income' => $income,
            'expenses' => $expenses,
            'profit' => round($income - $expenses, 2),
            'margin' => $income > 0 ? round(($income - $expenses) / $income * 100, 2) : 0,
        ];
    }

    /** Income and expenses of the last months, the current month included. */
    public static function months(int $company, int $count = 12): Collection
    {
        return self::ledger($company)
            ->whereBetween('je.journal_date', [now()->startOfMonth()->subMonths($count - 1)->toDateString(), now()->endOfMonth()->toDateString()])
            ->selectRaw('DATE_FORMAT(je.journal_date, "%Y-%m") as month, SUM(' . self::INCOME . ') as revenue, SUM(' . self::EXPENSE . ') as expense')
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->map(fn ($row) => [
                'month' => $row->month,
                'revenue' => round((float) $row->revenue, 2),
                'expense' => round((float) $row->expense, 2),
                'profit' => round((float) $row->revenue - (float) $row->expense, 2),
            ]);
    }

    public static function growth(float $current, float $previous): float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 2) : 0;
    }

    /** Cash accounts and bank accounts, as on the Accounting dashboard. */
    public static function cash(int $company): float
    {
        $cash = DB::table('chart_of_accounts')->where('created_by', $company)->whereIn('account_code', ['1000', '1005'])->pluck('current_balance', 'id');
        $banks = DB::table('bank_accounts')->where('created_by', $company)->where('is_active', 1)->whereIn('account_type', ['0', '1'])
            ->get(['gl_account_id', 'current_balance'])
            ->reject(fn ($bank) => $bank->gl_account_id && $cash->has($bank->gl_account_id));
        $accounts = $banks->pluck('gl_account_id')->filter()->unique();

        $bank = $accounts->isNotEmpty() && class_exists(TrialBalanceService::class)
            ? collect(app(TrialBalanceService::class)->generateTrialBalance(now()->startOfYear()->toDateString(), now()->toDateString())['accounts'])
                ->whereIn('id', $accounts->all())->sum('closing_balance') + $banks->whereNull('gl_account_id')->sum('current_balance')
            : $banks->sum('current_balance');

        return round((float) $cash->sum() + (float) $bank, 2);
    }

    /** What is still unpaid on 'sales_invoices' or 'purchase_invoices'. */
    public static function open(string $table, int $company): Builder
    {
        return DB::table($table)->where($table . '.created_by', $company)->whereIn($table . '.status', self::OPEN)->where($table . '.balance_amount', '>', 0);
    }

    public static function overdue(string $table, int $company): Builder
    {
        return self::open($table, $company)->where($table . '.due_date', '<', now()->toDateString());
    }

    public static function total(Builder $query, string $table, string $column): float
    {
        return round((float) $query->sum(DB::raw(self::base($table, $column))), 2);
    }

    /** Products only: services have no stock. One row per product over all warehouses, valued at cost. */
    public static function stock(int $company): Collection
    {
        return DB::table('product_service_items as psi')
            ->leftJoin('warehouse_stocks as ws', 'ws.product_id', '=', 'psi.id')
            ->where('psi.created_by', $company)
            ->where('psi.is_active', 1)
            ->where('psi.type', '!=', 'service')
            ->groupBy('psi.id', 'psi.purchase_price')
            ->selectRaw('psi.id, COALESCE(SUM(ws.quantity), 0) as quantity, COALESCE(SUM(ws.quantity), 0) * COALESCE(psi.purchase_price, 0) as value')
            ->get();
    }
}
