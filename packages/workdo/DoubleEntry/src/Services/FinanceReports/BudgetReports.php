<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Services\CostCentres;
use Workdo\DoubleEntry\Models\GlBudget;

/**
 * Finance phase 2, Planning B1a (Shakir #47): Budget vs Actual.
 *
 * Amounts are natural: income accounts positive when credit, every other account positive when debit.
 * Actual = posted journal lines only (never floored at 0). Budget = lines of the chosen approved budget or
 * forecast for the months the period touches. Variance = Actual - Budget.
 * B1b stage 4 (Shakir #53): Outstanding commitment from purchase orders (PoCommitments), shown apart from Actual,
 * with "Actual + commitment" and "Remaining budget" as separately labelled columns.
 * B1b stage 5 (Shakir #48): when a forecast is chosen, its source budget is shown as "Original budget" next to it,
 * and closed-month actuals that no longer match the ledger are flagged.
 */
class BudgetReports
{
    private const GROUPS = [
        'revenue' => 'Revenue',
        'cost_of_sales' => 'Cost of Sales',
        'operating_expenses' => 'Operating Expenses',
        'other_income' => 'Other Income',
        'finance_costs' => 'Finance Costs',
        'tax' => 'Tax',
    ];

    public function __construct(private LedgerHelper $ledger, private PoCommitments $commitments, private ForecastActuals $forecastActuals)
    {
    }

    /** Approved, non-archived budgets and forecasts the report can use, newest first. */
    public static function options(): array
    {
        return GlBudget::where('created_by', creatorId())->where('status', 'approved')
            ->orderByDesc('fiscal_year_start')->orderByDesc('id')
            ->get(['id', 'name', 'kind', 'fiscal_year_start'])
            ->map(fn ($budget) => ['id' => $budget->id, 'label' => $budget->name.' ('.__($budget->kind === 'forecast' ? 'Forecast' : 'Budget').', '.$budget->fiscal_year_start->format('M Y').')'])
            ->all();
    }

    /** The approved budget the filters point to, or the newest approved one. Another company's id is refused. */
    public function budget(array $filters): ?GlBudget
    {
        $query = GlBudget::where('created_by', creatorId())->where('status', 'approved');
        if (!empty($filters['budget'])) {
            $budget = (clone $query)->whereKey((int) $filters['budget'])->first();
            if (!$budget) {
                throw ValidationException::withMessages(['budget' => __('Choose an approved budget of this company.')]);
            }

            return $budget;
        }

        return $query->orderByDesc('fiscal_year_start')->orderByDesc('id')->first();
    }

    public function budgetVsActual(array $filters): array
    {
        $columns = [
            ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
            ['key' => 'budget', 'label' => __('Budget'), 'type' => 'money'],
            ['key' => 'actual', 'label' => __('Actual'), 'type' => 'money'],
            ['key' => 'variance', 'label' => __('Variance (Actual - Budget)'), 'type' => 'money'],
            ['key' => 'variance_pct', 'label' => __('Variance %'), 'type' => 'percent'],
            ['key' => 'commitment', 'label' => __('Outstanding commitment'), 'type' => 'money'],
            ['key' => 'actual_commitment', 'label' => __('Actual + commitment'), 'type' => 'money'],
            ['key' => 'remaining', 'label' => __('Remaining budget'), 'type' => 'money'],
        ];
        $budget = $this->budget($filters);
        if (!$budget) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [],
                'notes' => [__('No approved budget yet. Create one under Accounting > Budgets and approve it.')]];
        }

        $centre = CostCentres::filter($filters['cost_centre'] ?? null);
        $accounts = $this->ledger->accounts();
        $budgetAmounts = $this->budgetAmounts($budget, $filters, $centre);
        $source = $budget->kind === 'forecast' ? GlBudget::where('created_by', creatorId())->find($budget->source_budget_id) : null;
        $original = $source ? $this->budgetAmounts($source, $filters, $centre) : null;
        if ($budget->kind === 'forecast') {
            // The budget column is the forecast; the source budget sits next to it.
            $columns[1]['label'] = __('Forecast');
            array_splice($columns, 1, 0, [['key' => 'original', 'label' => __('Original budget'), 'type' => 'money']]);
        }
        $actualAmounts = $this->actualAmounts($filters, $centre);
        $costCentre = $centre?->value();
        // PO lines carry no cost centre, so a cost-centre filtered report cannot include commitments.
        $commit = $centre ? null : $this->commitments->totals($filters['from_date'], $filters['to_date']);
        $inventoryId = $commit ? $this->inventoryAccountId($accounts) : null;
        if ($commit && $commit['stock'] != 0.0 && $inventoryId === null) {
            // No 1200 account: stock commitments join the no-account row rather than disappearing.
            $commit['none'] = round($commit['none'] + $commit['stock'], 2);
            $commit['stock'] = 0.0;
        }
        $poDrill = fn (string $bucket) => DrillDown::documents('po_commitments', ['from' => $filters['from_date'], 'to' => $filters['to_date'], 'bucket' => $bucket]);

        $rows = [];
        $totals = ['budget' => 0.0, 'actual' => 0.0];
        $netIds = [];
        $used = array_values(array_unique([...array_keys($budgetAmounts), ...array_keys($actualAmounts), ...array_keys($original ?? [])]));

        foreach (self::GROUPS as $group => $label) {
            $ids = array_values(array_filter($used, fn ($id) => isset($accounts[$id]) && $this->ledger->incomeGroup($accounts[$id]) === $group));
            if (!$ids) {
                continue;
            }
            usort($ids, fn ($a, $b) => strcmp($accounts[$a]['code'], $accounts[$b]['code']));
            $rows[] = ['account' => __($label), '_style' => 'section'];
            $sign = in_array($group, ['revenue', 'other_income'], true) ? -1 : 1;
            $sum = ['budget' => 0.0, 'actual' => 0.0, 'original' => 0.0];
            foreach ($ids as $id) {
                $row = $this->row($accounts[$id]['label'], $budgetAmounts[$id] ?? 0.0, $sign * ($actualAmounts[$id] ?? 0.0), $commit ? 0.0 : null);
                $row['level'] = 1;
                $row['_drill'] = ['actual' => DrillDown::ledger([$id], $filters['from_date'], $filters['to_date'], $sign, 'net', $costCentre)];
                if ($budget->kind === 'forecast') {
                    $row['original'] = round($original[$id] ?? 0.0, 2);
                    $sum['original'] += $row['original'];
                }
                $rows[] = $row;
                $sum['budget'] += $row['budget'];
                $sum['actual'] += $row['actual'];
            }
            $subtotal = $this->row(__('Total').' '.__($label), $sum['budget'], $sum['actual'], $commit ? 0.0 : null);
            $subtotal['_style'] = 'subtotal';
            if ($budget->kind === 'forecast') {
                $subtotal['original'] = round($sum['original'], 2);
                $totals['original'] = ($totals['original'] ?? 0.0) + ($sign === -1 ? 1 : -1) * $sum['original'];
            }
            $subtotal['_drill'] = ['actual' => DrillDown::ledger($ids, $filters['from_date'], $filters['to_date'], $sign, 'net', $costCentre)];
            $rows[] = $subtotal;
            // Net Profit = income - costs.
            $netSign = $sign === -1 ? 1 : -1;
            $netIds = [...$netIds, ...$ids];
            $totals['budget'] += $netSign * $sum['budget'];
            $totals['actual'] += $netSign * $sum['actual'];
        }
        if ($netIds) {
            $netRow = $this->row(__('Net Profit'), $totals['budget'], $totals['actual'], $commit ? 0.0 : null);
            $netRow['_style'] = 'total';
            if ($budget->kind === 'forecast') {
                $netRow['original'] = round($totals['original'] ?? 0.0, 2);
            }
            $netRow['_drill'] = ['actual' => DrillDown::ledger($netIds, $filters['from_date'], $filters['to_date'], -1, 'net', $costCentre)];
            $rows[] = $netRow;
        }

        // Budgeted balance-sheet accounts are listed after the income statement, outside Net Profit.
        $other = array_values(array_filter($used, fn ($id) => isset($accounts[$id]) && $this->ledger->incomeGroup($accounts[$id]) === null));
        if ($commit && $commit['stock'] != 0.0 && !in_array($inventoryId, $other, true)) {
            $other[] = $inventoryId;
        }
        if ($other) {
            usort($other, fn ($a, $b) => strcmp($accounts[$a]['code'], $accounts[$b]['code']));
            $otherRows = [];
            foreach ($other as $id) {
                $stockCommit = $commit && $id === $inventoryId ? $commit['stock'] : 0.0;
                if (!isset($budgetAmounts[$id]) && !isset($original[$id]) && $stockCommit == 0.0) {
                    continue;
                }
                $row = $this->row($accounts[$id]['label'], $budgetAmounts[$id] ?? 0.0, $actualAmounts[$id] ?? 0.0, $commit ? $stockCommit : null);
                if ($stockCommit != 0.0) {
                    $row['account'] .= ' '.__('(commitment: provisional stock mapping)');
                }
                if ($budget->kind === 'forecast') {
                    $row['original'] = round($original[$id] ?? 0.0, 2);
                }
                $row['level'] = 1;
                $row['_drill'] = ['actual' => DrillDown::ledger([$id], $filters['from_date'], $filters['to_date'], 1, 'net', $costCentre)]
                    + ($stockCommit != 0.0 ? ['commitment' => $poDrill('stock')] : []);
                $otherRows[] = $row;
            }
            if ($otherRows) {
                $rows[] = ['account' => __('Other budgeted accounts (movement in the period)'), '_style' => 'section'];
                array_push($rows, ...$otherRows);
            }
        }
        if ($commit && ($commit['none'] != 0.0 || $commit['unknown'] > 0)) {
            $rows[] = ['account' => __('Purchase order commitments without an account'), '_style' => 'section'];
            $row = $this->row(__('Committed, no account (services and lines without a stock product)'), 0.0, 0.0, $commit['none']);
            $row['level'] = 1;
            $row['_drill'] = ['commitment' => $poDrill('none')];
            $rows[] = $row;
        }
        if ($commit && $commit['unknown'] > 0) {
            $rows[] = ['account' => __('PO lines of unknown value (exchange rate missing): :count', ['count' => $commit['unknown']]),
                'commitment' => __('Unknown'), 'actual_commitment' => __('Unknown'), 'remaining' => __('Unknown'), 'level' => 1,
                '_drill' => ['commitment' => $poDrill('unknown')]];
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => $budget->kind === 'forecast' ? __('Forecast used') : __('Budget used'), 'value' => $budget->name, 'type' => 'text'],
                ...($budget->kind === 'forecast' ? [['label' => __('Original budget'), 'value' => $source?->name ?? __('Not found'), 'type' => 'text']] : []),
                ['label' => __('Budgeted Net Profit'), 'value' => round($totals['budget'], 2), 'type' => 'money'],
                ['label' => __('Actual Net Profit'), 'value' => round($totals['actual'], 2), 'type' => 'money'],
                ...$this->commitmentSummary($commit, $poDrill),
            ],
            'notes' => [
                __('Actual comes from posted journal lines only. Negative actuals are shown as they are.'),
                __('Income lines are positive when credit; cost and other lines are positive when debit. For costs, a positive variance means spending above budget.'),
                __('The budget covers every month the period touches: :from to :to.', ['from' => substr($filters['from_date'], 0, 7), 'to' => substr($filters['to_date'], 0, 7)]),
                __('Budgets of the older Budget Planner add-on are not included.'),
                ...$this->commitmentNotes($commit, $filters),
                ...$this->forecastNotes($budget),
            ],
        ];
    }

    /** @param float|null $commitment null = commitments excluded (cost-centre filter) */
    private function row(string $label, float $budget, float $actual, ?float $commitment = null): array
    {
        $budget = round($budget, 2);
        $actual = round($actual, 2);
        $variance = round($actual - $budget, 2);
        $row = ['account' => $label, 'budget' => $budget, 'actual' => $actual, 'variance' => $variance,
            'variance_pct' => abs($budget) >= 0.005 ? round($variance / abs($budget) * 100, 1) : null];
        if ($commitment === null) {
            $excluded = __('Excluded');

            return $row + ['commitment' => $excluded, 'actual_commitment' => $excluded, 'remaining' => $excluded];
        }
        $commitment = round($commitment, 2);

        return $row + ['commitment' => $commitment, 'actual_commitment' => round($actual + $commitment, 2),
            'remaining' => round($budget - $actual - $commitment, 2)];
    }

    private function inventoryAccountId(array $accounts): ?int
    {
        foreach ($accounts as $id => $account) {
            if (($account['code'] ?? null) === '1200') {
                return (int) $id;
            }
        }

        return null;
    }

    private function commitmentSummary(?array $commit, \Closure $poDrill): array
    {
        if (!$commit) {
            return [['label' => __('Outstanding commitment'), 'value' => __('Excluded (cost centre filter)'), 'type' => 'text']];
        }
        $total = round($commit['stock'] + $commit['none'], 2);
        $label = $commit['unknown'] > 0 ? __(':label (known values only)', ['label' => __('Outstanding commitment')]) : __('Outstanding commitment');

        return [['label' => $label, 'value' => $total, 'type' => 'money', '_drill' => $poDrill('all')]];
    }

    private function forecastNotes(GlBudget $budget): array
    {
        if ($budget->kind !== 'forecast') {
            return [];
        }
        $notes = [__('Forecast months inside the closed accounting period hold the posted actual as it was when the forecast was saved or approved.')];
        $changed = count($this->forecastActuals->changed($budget));
        if ($changed > 0) {
            $notes[] = __(':count closed-month forecast amount(s) differ from the current posted actual (for example after a month was reopened). The approved forecast was not changed; make a new forecast version to use the new actuals.', ['count' => $changed]);
        }

        return $notes;
    }

    private function commitmentNotes(?array $commit, array $filters): array
    {
        if (!$commit) {
            return [__('Commitments are excluded because purchase order lines have no cost centre. Remaining budget here leaves out open purchase orders.')];
        }
        $notes = [
            __('Outstanding commitment = approved or issued purchase order lines not yet billed on a posted bill, at the net line value before document discount, shipping, adjustment and tax. Draft bills and goods receipts do not release a commitment.'),
            __('Purchase order lines have no purchase account: stock items are shown under 1200 Inventory as a provisional mapping; services are shown without an account.'),
            __('A commitment falls in the month of its expected delivery date, or the order date when there is none, converted at the purchase order\'s own exchange rate.'),
        ];
        if ($commit['header'] === null) {
            $notes[] = __('Document discounts, shipping and adjustments of these purchase orders are not included; part of them is of unknown value (exchange rate missing).');
        } elseif ($commit['header'] != 0.0) {
            $notes[] = __('Document discounts, shipping and adjustments of these purchase orders are not included: :amount net.', ['amount' => number_format($commit['header'], 2)]);
        }
        if ($commit['unknown'] > 0) {
            $notes[] = __(':count purchase order line(s) have no exchange rate: their value is unknown and left out of the totals.', ['count' => $commit['unknown']]);
        }
        if ($commit['flags'] > 0) {
            $notes[] = __(':count purchase order line(s) are flagged (billed more than ordered, or a rate that needs review). Open the commitment figure to see them.', ['count' => $commit['flags']]);
        }
        $unlinked = $this->commitments->unlinkedBills($filters['from_date'], $filters['to_date']);
        if ($unlinked['count'] > 0) {
            $notes[] = __(':count posted bill(s) in the period are not linked to a purchase order line; their cost is in Actual. :ref of them name a purchase order in their reference (possible match, review).', ['count' => $unlinked['count'], 'ref' => $unlinked['with_reference']]);
        }

        return $notes;
    }

    /** Budget per account for the months the period touches, in natural sign (shared with the comparative statement). */
    private function budgetAmounts(GlBudget $budget, array $filters, $centre): array
    {
        return app(BudgetAmounts::class)->forPeriod($budget, $filters['from_date'], $filters['to_date'], $centre);
    }

    /** Posted movement (debit - credit) per account in the period. */
    private function actualAmounts(array $filters, $centre): array
    {
        $query = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$filters['from_date'], $filters['to_date']]);
        if ($centre) {
            $centre->apply($query, 'i');
        }

        return $query->groupBy('i.account_id')->selectRaw('i.account_id, SUM(i.debit_amount) - SUM(i.credit_amount) as amount')
            ->pluck('amount', 'account_id')->map(fn ($amount) => (float) $amount)->all();
    }
}
