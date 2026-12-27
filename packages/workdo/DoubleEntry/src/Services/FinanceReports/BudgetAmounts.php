<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Models\GlBudget;

/**
 * Finance phase 2, Planning B1a/B1c: budget amounts per account, shared by Budget vs Actual and the budget column of
 * the comparative income statement so both always show the same figures. Read-only.
 *
 * Amounts are natural (income positive when credit, every other account positive when debit) and cover every month
 * the period touches.
 */
class BudgetAmounts
{
    /** @param object|null $centre a cost-centre filter with apply($query, $alias), or null for all cost centres */
    public function forPeriod(GlBudget $budget, string $from, string $to, $centre = null): array
    {
        $query = DB::table('gl_budget_lines as l')
            ->where('l.gl_budget_id', $budget->id)
            ->whereBetween('l.month', [substr($from, 0, 7), substr($to, 0, 7)]);
        if ($centre) {
            $centre->apply($query, 'l');
        }

        return $query->groupBy('l.account_id')->selectRaw('l.account_id, SUM(l.amount) as amount')->pluck('amount', 'account_id')
            ->map(fn ($amount) => (float) $amount)->all();
    }
}
