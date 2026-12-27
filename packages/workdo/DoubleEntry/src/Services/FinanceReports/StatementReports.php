<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;

class StatementReports
{
    /** Project filter of the comparative income statement (C1b), used by drill(). */
    private ?string $project = null;

    public function __construct(private LedgerHelper $ledger)
    {
    }

    /**
     * Income statement with comparisons: selected period, the period just before it (same length),
     * the same period last year, change against last year, year to date and prior year to date.
     */
    public function incomeStatementComparative(array $filters): array
    {
        $periods = LedgerHelper::comparisonPeriods($filters['from_date'], $filters['to_date']);
        // B1c (Shakir #64): optional budget or forecast column for this period only, never chosen by default.
        // Same amounts as Budget vs Actual (BudgetAmounts, all cost centres: this report has no cost-centre filter).
        // C1b (#63): optional project on every period column and drill-down. Budget lines have no project, so a
        // budget column cannot be combined with a project filter.
        $this->project = ($filters['project'] ?? '') === '' ? null : $filters['project'];
        if ($this->project !== null && !empty($filters['budget'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['project' => __('A budget column cannot be shown with a project filter: budget lines have no project.')]);
        }
        $budget = !empty($filters['budget']) ? app(BudgetReports::class)->budget($filters) : null;
        $budgetMap = $budget ? app(BudgetAmounts::class)->forPeriod($budget, $filters['from_date'], $filters['to_date']) : null;

        $movements = [];
        foreach ($periods as $name => [$start, $end]) {
            $movements[$name] = $this->ledger->movements($start, $end, $this->project);
        }

        $groups = [
            'revenue' => ['label' => __('Revenue'), 'sign' => 1],
            'cost_of_sales' => ['label' => __('Cost of Sales'), 'sign' => -1],
            'operating_expenses' => ['label' => __('Operating Expenses'), 'sign' => -1],
            'other_income' => ['label' => __('Other Income'), 'sign' => 1],
            'finance_costs' => ['label' => __('Finance Costs'), 'sign' => -1],
            'tax' => ['label' => __('Tax'), 'sign' => -1],
        ];

        $lines = array_fill_keys(array_keys($groups), []);
        $ids = array_fill_keys(array_keys($groups), []);
        $totals = [];
        foreach (array_keys($groups) as $group) {
            $totals[$group] = array_fill_keys(array_keys($periods), 0.0) + ($budgetMap !== null ? ['budget' => 0.0] : []);
        }

        foreach ($this->ledger->accounts() as $id => $account) {
            $group = $this->ledger->incomeGroup($account);
            if ($group === null) {
                continue;
            }
            $values = [];
            $hasValue = false;
            foreach (array_keys($periods) as $name) {
                // Revenue is shown as a positive credit amount, expenses as a positive debit amount.
                $amount = ($movements[$name][$id] ?? 0) * ($groups[$group]['sign'] === 1 ? -1 : 1);
                $values[$name] = round($amount, 2);
                $totals[$group][$name] += $amount;
                $hasValue = $hasValue || abs($amount) >= 0.005;
            }
            if ($budgetMap !== null) {
                $values['budget'] = round($budgetMap[$id] ?? 0.0, 2);
                $totals[$group]['budget'] += $values['budget'];
                $hasValue = $hasValue || abs($values['budget']) >= 0.005;
            }
            if ($hasValue) {
                $ids[$group][] = $id;
                $lines[$group][] = $this->row($account['label'], $values) + $this->drill([$id], $groups[$group]['sign'] === 1 ? -1 : 1, $periods);
            }
        }

        $rows = [];
        $result = fn (array $add, array $subtract) => $this->combine($totals, $periods, $add, $subtract);
        // Profit lines mix income and expense accounts: credits count as plus, debits as minus.
        $profitDrill = fn (array ...$names) => $this->drill(array_merge(...array_map(fn ($group) => $ids[$group], array_merge(...$names))), -1, $periods);

        foreach (['revenue', 'cost_of_sales'] as $group) {
            $this->appendGroup($rows, $groups[$group]['label'], $lines[$group], $totals[$group], $this->drill($ids[$group], $groups[$group]['sign'] === 1 ? -1 : 1, $periods));
        }
        $rows[] = $this->row(__('Gross Profit'), $result(['revenue'], ['cost_of_sales']), 'subtotal') + $profitDrill(['revenue', 'cost_of_sales']);

        $this->appendGroup($rows, $groups['operating_expenses']['label'], $lines['operating_expenses'], $totals['operating_expenses'], $this->drill($ids['operating_expenses'], 1, $periods));
        $rows[] = $this->row(__('Operating Profit'), $result(['revenue'], ['cost_of_sales', 'operating_expenses']), 'subtotal') + $profitDrill(['revenue', 'cost_of_sales', 'operating_expenses']);

        foreach (['other_income', 'finance_costs'] as $group) {
            $this->appendGroup($rows, $groups[$group]['label'], $lines[$group], $totals[$group], $this->drill($ids[$group], $groups[$group]['sign'] === 1 ? -1 : 1, $periods));
        }
        $rows[] = $this->row(__('Profit Before Tax'), $result(['revenue', 'other_income'], ['cost_of_sales', 'operating_expenses', 'finance_costs']), 'subtotal')
            + $profitDrill(['revenue', 'other_income', 'cost_of_sales', 'operating_expenses', 'finance_costs']);

        $this->appendGroup($rows, $groups['tax']['label'], $lines['tax'], $totals['tax'], $this->drill($ids['tax'], 1, $periods));
        $net = $result(['revenue', 'other_income'], ['cost_of_sales', 'operating_expenses', 'finance_costs', 'tax']);
        $rows[] = $this->row(__('Net Profit'), $net, 'total') + $profitDrill(array_keys($groups));

        $label = fn (array $period) => $period[0].' - '.$period[1];

        $budgetColumns = $budget ? [
            ['key' => 'budget', 'label' => $budget->kind === 'forecast' ? __('Forecast') : __('Budget'), 'hint' => $budget->name, 'type' => 'money'],
            ['key' => 'budget_variance', 'label' => __('Variance to budget'), 'type' => 'money'],
        ] : [];

        return [
            'columns' => [
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'current', 'label' => __('This Period'), 'hint' => $label($periods['current']), 'type' => 'money'],
                ...$budgetColumns,
                ['key' => 'prior_period', 'label' => __('Prior Period'), 'hint' => $label($periods['prior_period']), 'type' => 'money'],
                ['key' => 'prior_year', 'label' => __('Same Period Last Year'), 'hint' => $label($periods['prior_year']), 'type' => 'money'],
                ['key' => 'change', 'label' => __('Change vs Last Year'), 'type' => 'money'],
                ['key' => 'change_percent', 'label' => __('Change %'), 'type' => 'percent'],
                ['key' => 'ytd', 'label' => __('Year to Date'), 'hint' => $label($periods['ytd']), 'type' => 'money'],
                ['key' => 'prior_ytd', 'label' => __('Prior Year to Date'), 'hint' => $label($periods['prior_ytd']), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Net Profit This Period'), 'value' => $net['current'], 'type' => 'money'],
                ['label' => __('Same Period Last Year'), 'value' => $net['prior_year'], 'type' => 'money'],
                ['label' => __('Net Profit Year to Date'), 'value' => $net['ytd'], 'type' => 'money'],
                ...($budget ? [['label' => $budget->kind === 'forecast' ? __('Forecast Net Profit') : __('Budgeted Net Profit'), 'value' => round($net['budget'], 2), 'type' => 'money']] : []),
            ],
            'notes' => [
                __('Prior period = the same number of days just before the selected period.'),
                __('Only posted journals are counted.'),
                ...($this->project !== null ? [__('Project filter: only income and expense lines carry a project; every column uses the same filter.')] : []),
                ...($budget ? [__('Budget column: :name, every month the period touches, all cost centres. Variance to budget = This Period - Budget. The same figures as Budget vs Actual.', ['name' => $budget->name])] : []),
            ],
        ];
    }

    /**
     * Cash flow by the indirect method: profit, add back non-cash items, then the change in every
     * other balance sheet account. Each non-cash account's cash effect is minus its net movement,
     * so the statement always ties to the real change in the cash and bank accounts.
     */
    public function cashFlowIndirect(array $filters): array
    {
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $dayBefore = Carbon::parse($from)->subDay()->toDateString();

        $movements = $this->ledger->movements($from, $to);
        $profit = $this->ledger->profit($from, $to);

        $sections = ['adjustments' => [], 'working_capital' => [], 'investing' => [], 'financing' => [], 'other' => []];
        $sectionTotals = array_fill_keys(array_keys($sections), 0.0);
        $sectionIds = array_fill_keys(array_keys($sections), []);
        $profitIds = $this->ledger->idsWhere(fn ($account) => in_array($account['category'], ['revenue', 'expenses'], true));
        $cashIds = $this->ledger->idsWhere(fn ($account) => $account['is_cash']);
        // Every line is minus the movement of its accounts, so credits open as plus.
        $drill = fn (array $ids) => ['amount' => DrillDown::ledger($ids, $from, $to, -1)];

        foreach ($this->ledger->accounts() as $id => $account) {
            $movement = $movements[$id] ?? 0;
            if ($account['is_cash'] || in_array($account['category'], ['revenue', 'expenses'], true) || abs($movement) < 0.005) {
                continue;
            }
            $section = match (true) {
                $account['is_accumulated_depreciation'] => 'adjustments',
                $account['category'] === 'assets' && in_array($account['type_code'], ['FA', 'OA'], true) => 'investing',
                $account['category'] === 'assets' => 'working_capital',
                $account['category'] === 'liabilities' && $account['type_code'] === 'LTL' => 'financing',
                $account['category'] === 'liabilities' => 'working_capital',
                $account['category'] === 'equity' => 'financing',
                default => 'other',
            };
            $effect = round(-$movement, 2);
            $sections[$section][] = ['item' => $account['label'], 'amount' => $effect, 'level' => 1, '_drill' => $drill([$id])];
            $sectionTotals[$section] += $effect;
            $sectionIds[$section][] = $id;
        }

        $openingCash = 0.0;
        $closingCash = 0.0;
        $before = $this->ledger->balancesAsOf($dayBefore);
        $after = $this->ledger->balancesAsOf($to);
        foreach ($this->ledger->accounts() as $id => $account) {
            if ($account['is_cash']) {
                $openingCash += $before[$id] ?? 0;
                $closingCash += $after[$id] ?? 0;
            }
        }

        $operating = $profit + $sectionTotals['adjustments'] + $sectionTotals['working_capital'] + $sectionTotals['other'];
        $netChange = $operating + $sectionTotals['investing'] + $sectionTotals['financing'];
        $difference = round(($closingCash - $openingCash) - $netChange, 2);

        $rows = [['item' => __('Cash Flow from Operating Activities'), 'amount' => null, '_style' => 'section']];
        $rows[] = ['item' => __('Net profit for the period'), 'amount' => round($profit, 2), 'level' => 1, '_drill' => $drill($profitIds)];
        if ($sections['adjustments']) {
            $rows[] = ['item' => __('Add back non-cash items (depreciation)'), 'amount' => null, 'level' => 1, '_style' => 'label'];
            array_push($rows, ...$sections['adjustments']);
        }
        if ($sections['working_capital']) {
            $rows[] = ['item' => __('Changes in working capital'), 'amount' => null, 'level' => 1, '_style' => 'label'];
            array_push($rows, ...$sections['working_capital']);
        }
        array_push($rows, ...$sections['other']);
        $rows[] = ['item' => __('Net cash from operating activities'), 'amount' => round($operating, 2), '_style' => 'subtotal',
            '_drill' => $drill(array_merge($profitIds, $sectionIds['adjustments'], $sectionIds['working_capital'], $sectionIds['other']))];

        $rows[] = ['item' => __('Cash Flow from Investing Activities'), 'amount' => null, '_style' => 'section'];
        array_push($rows, ...$sections['investing']);
        $rows[] = ['item' => __('Net cash from investing activities'), 'amount' => round($sectionTotals['investing'], 2), '_style' => 'subtotal', '_drill' => $drill($sectionIds['investing'])];

        $rows[] = ['item' => __('Cash Flow from Financing Activities'), 'amount' => null, '_style' => 'section'];
        array_push($rows, ...$sections['financing']);
        $rows[] = ['item' => __('Net cash from financing activities'), 'amount' => round($sectionTotals['financing'], 2), '_style' => 'subtotal', '_drill' => $drill($sectionIds['financing'])];

        $rows[] = ['item' => __('Net change in cash'), 'amount' => round($netChange, 2), '_style' => 'total',
            '_drill' => $difference == 0.0 ? ['amount' => DrillDown::ledger($cashIds, $from, $to)] : null];
        $rows[] = ['item' => __('Cash and bank at start'), 'amount' => round($openingCash, 2), '_drill' => ['amount' => DrillDown::ledger($cashIds, null, $dayBefore)]];
        $rows[] = ['item' => __('Cash and bank at end'), 'amount' => round($closingCash, 2), '_style' => 'total', '_drill' => ['amount' => DrillDown::ledger($cashIds, null, $to)]];
        if (abs($difference) >= 0.01) {
            $rows[] = ['item' => __('Difference (check the cash account setup)'), 'amount' => $difference, '_style' => 'warning'];
        }

        return [
            'columns' => [
                ['key' => 'item', 'label' => __('Item'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Net Cash from Operations'), 'value' => round($operating, 2), 'type' => 'money'],
                ['label' => __('Net Change in Cash'), 'value' => round($netChange, 2), 'type' => 'money'],
                ['label' => __('Cash and Bank at End'), 'value' => round($closingCash, 2), 'type' => 'money'],
            ],
            'notes' => [
                __('Cash accounts = accounts linked to a bank account, plus asset accounts 1000-1099.'),
                __('Positive amounts bring cash in; negative amounts take cash out.'),
            ],
        ];
    }

    /**
     * Movements in each equity account, plus profit not yet transferred to retained earnings
     * (this system does not close years, so past profits stay in the income accounts).
     */
    public function changesInEquity(array $filters): array
    {
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $dayBefore = Carbon::parse($from)->subDay()->toDateString();

        $before = $this->ledger->balancesAsOf($dayBefore);
        $after = $this->ledger->balancesAsOf($to);
        $totals = $this->ledger->periodTotals($from, $to);

        $rows = [];
        $sum = ['opening' => 0.0, 'increases' => 0.0, 'decreases' => 0.0, 'closing' => 0.0];
        $equityIds = [];

        foreach ($this->ledger->accounts() as $id => $account) {
            if ($account['category'] !== 'equity') {
                continue;
            }
            // Equity is a credit balance: show it as a positive number.
            $line = [
                'account' => $account['label'],
                'opening' => round(-($before[$id] ?? 0), 2),
                'increases' => round($totals[$id]['credit'] ?? 0, 2),
                'decreases' => round($totals[$id]['debit'] ?? 0, 2),
                'closing' => round(-($after[$id] ?? 0), 2),
            ];
            if (abs($line['opening']) + $line['increases'] + $line['decreases'] + abs($line['closing']) < 0.005) {
                continue;
            }
            $rows[] = $line + ['_drill' => [
                'opening' => DrillDown::ledger([$id], null, $dayBefore, -1),
                'increases' => DrillDown::ledger([$id], $from, $to, 1, 'credit'),
                'decreases' => DrillDown::ledger([$id], $from, $to, 1, 'debit'),
                'closing' => DrillDown::ledger([$id], null, $to, -1),
            ]];
            $equityIds[] = $id;
            foreach ($sum as $key => $value) {
                $sum[$key] += $line[$key];
            }
        }

        $profitBefore = 0.0;
        $profitAfter = 0.0;
        foreach ($this->ledger->accounts() as $id => $account) {
            if (in_array($account['category'], ['revenue', 'expenses'], true)) {
                $profitBefore -= $before[$id] ?? 0;
                $profitAfter -= $after[$id] ?? 0;
            }
        }
        $periodProfit = $profitAfter - $profitBefore;
        $profitLine = [
            'account' => __('Profit not yet transferred to retained earnings'),
            'opening' => round($profitBefore, 2),
            'increases' => round(max($periodProfit, 0), 2),
            'decreases' => round(max(-$periodProfit, 0), 2),
            'closing' => round($profitAfter, 2),
        ];
        $profitIds = $this->ledger->idsWhere(fn ($account) => in_array($account['category'], ['revenue', 'expenses'], true));
        $rows[] = $profitLine + ['_drill' => [
            'opening' => DrillDown::ledger($profitIds, null, $dayBefore, -1),
            'increases' => $periodProfit > 0 ? DrillDown::ledger($profitIds, $from, $to, -1) : null,
            'decreases' => $periodProfit < 0 ? DrillDown::ledger($profitIds, $from, $to, 1) : null,
            'closing' => DrillDown::ledger($profitIds, null, $to, -1),
        ]];
        foreach ($sum as $key => $value) {
            $sum[$key] += $profitLine[$key];
        }

        $rows[] = ['account' => __('Total Equity')] + array_map(fn ($value) => round($value, 2), $sum) + ['_style' => 'total', '_drill' => [
            'opening' => DrillDown::ledger(array_merge($equityIds, $profitIds), null, $dayBefore, -1),
            'closing' => DrillDown::ledger(array_merge($equityIds, $profitIds), null, $to, -1),
        ]];

        return [
            'columns' => [
                ['key' => 'account', 'label' => __('Equity Item'), 'type' => 'text'],
                ['key' => 'opening', 'label' => __('Opening'), 'type' => 'money'],
                ['key' => 'increases', 'label' => __('Increases'), 'type' => 'money'],
                ['key' => 'decreases', 'label' => __('Decreases'), 'type' => 'money'],
                ['key' => 'closing', 'label' => __('Closing'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Opening Equity'), 'value' => round($sum['opening'], 2), 'type' => 'money'],
                ['label' => __('Profit for the Period'), 'value' => round($periodProfit, 2), 'type' => 'money'],
                ['label' => __('Closing Equity'), 'value' => round($sum['closing'], 2), 'type' => 'money'],
            ],
            'notes' => [__('Closing equity matches total equity on the balance sheet for the same date.')],
        ];
    }

    private function row(string $label, array $values, ?string $style = null): array
    {
        $change = $values['current'] - $values['prior_year'];

        return [
            'account' => $label,
            'current' => round($values['current'], 2),
            'prior_period' => round($values['prior_period'], 2),
            'prior_year' => round($values['prior_year'], 2),
            'change' => round($change, 2),
            'change_percent' => abs($values['prior_year']) >= 0.005 ? round($change / abs($values['prior_year']) * 100, 1) : null,
            'ytd' => round($values['ytd'], 2),
            'prior_ytd' => round($values['prior_ytd'], 2),
            '_style' => $style,
        ] + (array_key_exists('budget', $values)
            ? ['budget' => round($values['budget'], 2), 'budget_variance' => round($values['current'] - $values['budget'], 2)]
            : []);
    }

    private function appendGroup(array &$rows, string $label, array $lines, array $total, array $drill = []): void
    {
        if (!$lines) {
            return;
        }
        $rows[] = ['account' => $label, '_style' => 'section'];
        foreach ($lines as $line) {
            $rows[] = $line + ['level' => 1];
        }
        $rows[] = $this->row(__('Total').' '.$label, $total, 'subtotal') + $drill;
    }

    /** The same accounts opened for every compared period: one instruction per amount column. */
    private function drill(array $ids, int $sign, array $periods): array
    {
        if (!$ids) {
            return [];
        }

        return ['_drill' => array_map(fn ($period) => DrillDown::ledger($ids, $period[0], $period[1], $sign, 'net', null, $this->project), $periods)];
    }

    private function combine(array $totals, array $periods, array $add, array $subtract): array
    {
        $result = [];
        // Every compared period, plus the budget column when there is one.
        foreach (array_keys(reset($totals)) as $name) {
            $value = 0.0;
            foreach ($add as $group) {
                $value += $totals[$group][$name];
            }
            foreach ($subtract as $group) {
                $value -= $totals[$group][$name];
            }
            $result[$name] = $value;
        }

        return $result;
    }
}
