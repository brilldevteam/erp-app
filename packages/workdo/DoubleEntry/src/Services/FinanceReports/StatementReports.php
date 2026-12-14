<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;

class StatementReports
{
    public function __construct(private LedgerHelper $ledger)
    {
    }

    /**
     * Income statement with comparisons: selected period, the period just before it (same length),
     * the same period last year, change against last year, year to date and prior year to date.
     */
    public function incomeStatementComparative(array $filters): array
    {
        $from = Carbon::parse($filters['from_date']);
        $to = Carbon::parse($filters['to_date']);
        // Whole months (a month, quarter or year): the prior period is the same number of months before.
        // Any other range: the same number of days before.
        $wholeMonths = $from->day === 1 && $to->isSameDay($to->copy()->endOfMonth());
        $months = ($to->year - $from->year) * 12 + ($to->month - $from->month) + 1;
        $priorStart = $wholeMonths
            ? $from->copy()->subMonthsNoOverflow($months)
            : $from->copy()->subDays((int) $from->diffInDays($to) + 1);

        $periods = [
            'current' => [$from->toDateString(), $to->toDateString()],
            'prior_period' => [$priorStart->toDateString(), $from->copy()->subDay()->toDateString()],
            'prior_year' => [$from->copy()->subYear()->toDateString(), $to->copy()->subYear()->toDateString()],
            'ytd' => [$to->copy()->startOfYear()->toDateString(), $to->toDateString()],
            'prior_ytd' => [$to->copy()->subYear()->startOfYear()->toDateString(), $to->copy()->subYear()->toDateString()],
        ];

        $movements = [];
        foreach ($periods as $name => [$start, $end]) {
            $movements[$name] = $this->ledger->movements($start, $end);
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
        $totals = [];
        foreach (array_keys($groups) as $group) {
            $totals[$group] = array_fill_keys(array_keys($periods), 0.0);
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
            if ($hasValue) {
                $lines[$group][] = $this->row($account['label'], $values);
            }
        }

        $rows = [];
        $result = fn (array $add, array $subtract) => $this->combine($totals, $periods, $add, $subtract);

        foreach (['revenue', 'cost_of_sales'] as $group) {
            $this->appendGroup($rows, $groups[$group]['label'], $lines[$group], $totals[$group]);
        }
        $rows[] = $this->row(__('Gross Profit'), $result(['revenue'], ['cost_of_sales']), 'subtotal');

        $this->appendGroup($rows, $groups['operating_expenses']['label'], $lines['operating_expenses'], $totals['operating_expenses']);
        $rows[] = $this->row(__('Operating Profit'), $result(['revenue'], ['cost_of_sales', 'operating_expenses']), 'subtotal');

        foreach (['other_income', 'finance_costs'] as $group) {
            $this->appendGroup($rows, $groups[$group]['label'], $lines[$group], $totals[$group]);
        }
        $rows[] = $this->row(__('Profit Before Tax'), $result(['revenue', 'other_income'], ['cost_of_sales', 'operating_expenses', 'finance_costs']), 'subtotal');

        $this->appendGroup($rows, $groups['tax']['label'], $lines['tax'], $totals['tax']);
        $net = $result(['revenue', 'other_income'], ['cost_of_sales', 'operating_expenses', 'finance_costs', 'tax']);
        $rows[] = $this->row(__('Net Profit'), $net, 'total');

        $label = fn (array $period) => $period[0].' - '.$period[1];

        return [
            'columns' => [
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'current', 'label' => __('This Period'), 'hint' => $label($periods['current']), 'type' => 'money'],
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
            ],
            'notes' => [
                __('Prior period = the same number of days just before the selected period.'),
                __('Only posted journals are counted.'),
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
            $sections[$section][] = ['item' => $account['label'], 'amount' => $effect, 'level' => 1];
            $sectionTotals[$section] += $effect;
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
        $rows[] = ['item' => __('Net profit for the period'), 'amount' => round($profit, 2), 'level' => 1];
        if ($sections['adjustments']) {
            $rows[] = ['item' => __('Add back non-cash items (depreciation)'), 'amount' => null, 'level' => 1, '_style' => 'label'];
            array_push($rows, ...$sections['adjustments']);
        }
        if ($sections['working_capital']) {
            $rows[] = ['item' => __('Changes in working capital'), 'amount' => null, 'level' => 1, '_style' => 'label'];
            array_push($rows, ...$sections['working_capital']);
        }
        array_push($rows, ...$sections['other']);
        $rows[] = ['item' => __('Net cash from operating activities'), 'amount' => round($operating, 2), '_style' => 'subtotal'];

        $rows[] = ['item' => __('Cash Flow from Investing Activities'), 'amount' => null, '_style' => 'section'];
        array_push($rows, ...$sections['investing']);
        $rows[] = ['item' => __('Net cash from investing activities'), 'amount' => round($sectionTotals['investing'], 2), '_style' => 'subtotal'];

        $rows[] = ['item' => __('Cash Flow from Financing Activities'), 'amount' => null, '_style' => 'section'];
        array_push($rows, ...$sections['financing']);
        $rows[] = ['item' => __('Net cash from financing activities'), 'amount' => round($sectionTotals['financing'], 2), '_style' => 'subtotal'];

        $rows[] = ['item' => __('Net change in cash'), 'amount' => round($netChange, 2), '_style' => 'total'];
        $rows[] = ['item' => __('Cash and bank at start'), 'amount' => round($openingCash, 2)];
        $rows[] = ['item' => __('Cash and bank at end'), 'amount' => round($closingCash, 2), '_style' => 'total'];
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
            $rows[] = $line;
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
        $rows[] = $profitLine;
        foreach ($sum as $key => $value) {
            $sum[$key] += $profitLine[$key];
        }

        $rows[] = ['account' => __('Total Equity')] + array_map(fn ($value) => round($value, 2), $sum) + ['_style' => 'total'];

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
        ];
    }

    private function appendGroup(array &$rows, string $label, array $lines, array $total): void
    {
        if (!$lines) {
            return;
        }
        $rows[] = ['account' => $label, '_style' => 'section'];
        foreach ($lines as $line) {
            $rows[] = $line + ['level' => 1];
        }
        $rows[] = $this->row(__('Total').' '.$label, $total, 'subtotal');
    }

    private function combine(array $totals, array $periods, array $add, array $subtract): array
    {
        $result = [];
        foreach (array_keys($periods) as $name) {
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
