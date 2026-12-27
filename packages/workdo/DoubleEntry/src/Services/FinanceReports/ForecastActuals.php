<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\GlBudget;
use Workdo\DoubleEntry\Models\GlBudgetLine;

/**
 * Finance phase 2, Planning B1b stage 5 (Shakir #48): forecast months inside a closed accounting period.
 *
 * A closed month of a draft forecast holds the posted actual per account, month and cost centre, stamped with
 * actual_locked_at. Amounts are natural: income accounts positive when credit, every other account positive when
 * debit, the same as budget lines. An approved forecast is never rewritten; changed() reports where its stored
 * actuals no longer match the ledger (for example after a month was reopened).
 */
class ForecastActuals
{
    public function __construct(private LedgerHelper $ledger, private PeriodLock $periodLock)
    {
    }

    /** Months of the budget year that fall inside the company's closed period. Call inside the transaction. */
    public function closedMonths(GlBudget $budget): array
    {
        $company = (int) $budget->created_by;

        return array_values(array_filter($budget->months(), fn (string $month) => $this->periodLock->isClosed($company,
            Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->toDateString())));
    }

    /**
     * Replace the closed months of a draft forecast with posted actuals: income statement accounts, plus any other
     * account the forecast already budgets in that month. Returns the number of lines written.
     */
    public function fill(GlBudget $forecast, ?array $closed = null, array $alsoAccounts = []): int
    {
        $closed ??= $this->closedMonths($forecast);
        if (!$closed || $forecast->kind !== 'forecast' || $forecast->status !== 'draft') {
            return 0;
        }
        $accounts = $this->ledger->accounts();
        $extra = GlBudgetLine::where('gl_budget_id', $forecast->id)->whereIn('month', $closed)->distinct()->pluck('account_id')->all();
        $wanted = array_keys(array_filter($accounts, fn ($account) => $this->ledger->incomeGroup($account) !== null));
        $wanted = array_values(array_unique([...$wanted, ...array_map('intval', $extra), ...$alsoAccounts]));

        GlBudgetLine::where('gl_budget_id', $forecast->id)->whereIn('month', $closed)->delete();
        $now = now();
        $written = 0;
        foreach ($this->actuals((int) $forecast->created_by, $closed, $wanted) as $key => $amount) {
            [$accountId, $month, $centre] = explode('|', $key);
            if (abs($amount) < 0.005) {
                continue;
            }
            GlBudgetLine::create(['gl_budget_id' => $forecast->id, 'account_id' => (int) $accountId, 'month' => $month,
                'cost_centre_id' => $centre === '' ? null : (int) $centre, 'amount' => round($amount, 2), 'actual_locked_at' => $now]);
            $written++;
        }

        return $written;
    }

    /** Keys "account|month" (cost centre ignored for the grid flag) whose stored actual differs from the ledger now. */
    public function changed(GlBudget $forecast): array
    {
        if ($forecast->kind !== 'forecast') {
            return [];
        }
        $locked = GlBudgetLine::where('gl_budget_id', $forecast->id)->whereNotNull('actual_locked_at')
            ->get(['account_id', 'month', 'cost_centre_id', 'amount']);
        if ($locked->isEmpty()) {
            return [];
        }
        $months = $locked->pluck('month')->unique()->values()->all();
        $current = $this->actuals((int) $forecast->created_by, $months, $locked->pluck('account_id')->unique()->map(fn ($id) => (int) $id)->all());
        $stored = [];
        foreach ($locked as $line) {
            $stored[$line->account_id.'|'.$line->month.'|'.($line->cost_centre_id ?? '')] = (float) $line->amount;
        }
        $changed = [];
        foreach (array_unique([...array_keys($stored), ...array_keys($current)]) as $key) {
            if (abs(($stored[$key] ?? 0.0) - ($current[$key] ?? 0.0)) >= 0.005) {
                [$accountId, $month] = explode('|', $key);
                $changed[$accountId.'|'.$month] = true;
            }
        }

        return array_keys($changed);
    }

    /** Posted actuals in natural sign, keyed "account|month|centre". */
    private function actuals(int $company, array $months, array $accountIds): array
    {
        if (!$months || !$accountIds) {
            return [];
        }
        sort($months);
        $from = $months[0].'-01';
        $to = Carbon::createFromFormat('Y-m-d', end($months).'-01')->endOfMonth()->toDateString();
        $accounts = $this->ledger->accounts();
        $rows = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$from, $to])
            ->whereIn('i.account_id', $accountIds)
            ->groupBy('i.account_id', 'i.cost_centre_id', DB::raw("DATE_FORMAT(j.journal_date, '%Y-%m')"))
            ->selectRaw("i.account_id, i.cost_centre_id, DATE_FORMAT(j.journal_date, '%Y-%m') as month, SUM(i.debit_amount) - SUM(i.credit_amount) as amount")
            ->get();
        $result = [];
        foreach ($rows as $row) {
            if (!in_array($row->month, $months, true) || !isset($accounts[$row->account_id])) {
                continue;
            }
            $sign = in_array($this->ledger->incomeGroup($accounts[$row->account_id]), ['revenue', 'other_income'], true) ? -1 : 1;
            $key = $row->account_id.'|'.$row->month.'|'.($row->cost_centre_id ?? '');
            $result[$key] = ($result[$key] ?? 0.0) + $sign * (float) $row->amount;
        }

        return $result;
    }
}
