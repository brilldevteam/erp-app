<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\FinanceProject;
use Workdo\Account\Services\CostCentres;

/**
 * Shakir #51 (C1b): profit by finance project, from posted journal lines that carry a project.
 *
 * Read only. Every income-statement group is shown per project, plus "Not assigned", so the total row
 * equals the finance income statement for the same period and cost centre. Projects reach the ledger only
 * on income and expense lines (C1a); see section 14 of docs/plans/finance-phase-2-planning-plan.md.
 */
class ProjectReports
{
    /** Group => [label, sign]: sign 1 shows credits as positive (income), -1 shows debits as positive (costs). */
    private const GROUPS = [
        'revenue' => ['Revenue', 1],
        'cost_of_sales' => ['Cost of Sales', -1],
        'other_income' => ['Other Income', 1],
        'operating_expenses' => ['Operating Expenses', -1],
        'finance_costs' => ['Finance Costs', -1],
        'tax' => ['Tax', -1],
    ];

    public function __construct(private LedgerHelper $ledger)
    {
    }

    /**
     * The project filter value: '' = all projects, 'none' = lines without a project, or this company's project id.
     * Anything else is refused, so another company's project id never runs a report.
     */
    public static function projectFilter(mixed $value): string
    {
        if ($value === null || $value === '' || $value === 'none') {
            return (string) $value;
        }
        if (!is_string($value) || !ctype_digit($value) || !FinanceProject::forCompany()->whereKey((int) $value)->exists()) {
            throw ValidationException::withMessages(['project' => __('The selected project is not available.')]);
        }

        return $value;
    }

    /** Projects for the report filter: every project of this company, closed ones labelled. */
    public static function options(): array
    {
        return FinanceProject::forCompany()->orderBy('code')->get(['id', 'code', 'name', 'status'])
            ->map(fn ($project) => ['id' => $project->id, 'label' => $project->code.' - '.$project->name.($project->status === 'active' ? '' : ' ('.__('Closed').')')])
            ->all();
    }

    public function profitability(array $filters): array
    {
        $accounts = array_filter($this->ledger->accounts(), fn ($account) => $this->ledger->incomeGroup($account) !== null);
        $groupIds = array_fill_keys(array_keys(self::GROUPS), []);
        foreach ($accounts as $id => $account) {
            $groupIds[$this->ledger->incomeGroup($account)][] = $id;
        }
        $accountGroup = [];
        foreach ($groupIds as $group => $ids) {
            foreach ($ids as $id) {
                $accountGroup[$id] = $group;
            }
        }

        $project = $filters['project'] ?? '';
        $centre = CostCentres::filter(($filters['cost_centre'] ?? '') === '' ? null : $filters['cost_centre']);

        // One grouped query for the whole period: amount per project and account.
        $query = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$filters['from_date'], $filters['to_date']])
            ->whereIn('i.account_id', array_keys($accounts) ?: [0])
            ->when($project === 'none', fn ($q) => $q->whereNull('i.project_id'))
            ->when(ctype_digit($project), fn ($q) => $q->where('i.project_id', (int) $project))
            ->groupBy('i.project_id', 'i.account_id')
            ->selectRaw('i.project_id, i.account_id, SUM(i.debit_amount) as debit, SUM(i.credit_amount) as credit');
        $centre?->apply($query, 'i');

        $sums = [];
        foreach ($query->get() as $row) {
            $key = $row->project_id === null ? 'none' : (string) (int) $row->project_id;
            $group = $accountGroup[(int) $row->account_id];
            $sums[$key][$group] = ($sums[$key][$group] ?? 0.0) + ((float) $row->credit - (float) $row->debit) * self::GROUPS[$group][1];
        }

        $projects = FinanceProject::forCompany()->whereIn('id', array_filter(array_keys($sums), 'ctype_digit'))->orderBy('code')->get();
        $keys = [...$projects->map(fn ($p) => (string) $p->id)->all(), ...(isset($sums['none']) ? ['none'] : [])];
        if (ctype_digit($project) && !$keys) {
            $keys = [$project];
        }
        $labels = $projects->mapWithKeys(fn ($p) => [(string) $p->id => $p->code.' - '.$p->name.($p->status === 'active' ? '' : ' ('.__('Closed').')')])->all()
            + ['none' => __('Not assigned')];
        if (ctype_digit($project) && !isset($labels[$project])) {
            $one = FinanceProject::forCompany()->find((int) $project);
            $labels[$project] = $one ? $one->code.' - '.$one->name : '';
        }

        $rows = [];
        $total = array_fill_keys(array_keys(self::GROUPS), 0.0);
        foreach ($keys as $key) {
            $values = $sums[$key] ?? [];
            $row = ['project' => $labels[$key] ?? '', '_drill' => []];
            foreach (array_keys(self::GROUPS) as $group) {
                $row[$group] = round($values[$group] ?? 0.0, 2);
                $total[$group] += $values[$group] ?? 0.0;
                if (abs($row[$group]) >= 0.005) {
                    $row['_drill'][$group] = DrillDown::ledger($groupIds[$group], $filters['from_date'], $filters['to_date'], self::GROUPS[$group][1] === 1 ? -1 : 1,
                        'net', $filters['cost_centre'] ?? null ?: null, $key);
                }
            }
            $rows[] = $this->withProfit($row);
        }
        $totalRow = ['project' => __('Total'), '_style' => 'total'];
        foreach (array_keys(self::GROUPS) as $group) {
            $totalRow[$group] = round($total[$group], 2);
        }
        $rows[] = $this->withProfit($totalRow);

        $columns = [['key' => 'project', 'label' => __('Project'), 'type' => 'text']];
        foreach (['revenue', 'cost_of_sales'] as $group) {
            $columns[] = ['key' => $group, 'label' => __(self::GROUPS[$group][0]), 'type' => 'money'];
        }
        $columns[] = ['key' => 'gross_profit', 'label' => __('Gross Profit'), 'type' => 'money'];
        $columns[] = ['key' => 'gross_margin', 'label' => __('Gross Margin %'), 'type' => 'percent'];
        foreach (['other_income', 'operating_expenses', 'finance_costs', 'tax'] as $group) {
            $columns[] = ['key' => $group, 'label' => __(self::GROUPS[$group][0]), 'type' => 'money'];
        }
        $columns[] = ['key' => 'net_profit', 'label' => __('Net Profit'), 'type' => 'money'];

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Revenue'), 'value' => round($total['revenue'], 2), 'type' => 'money'],
                ['label' => __('Net Profit'), 'value' => end($rows)['net_profit'], 'type' => 'money'],
                ['label' => __('Bill lines with a project matched to goods receipts'), 'value' => $this->grniMatchedLines($filters), 'type' => 'number'],
            ],
            'notes' => [
                __('Only income and expense lines carry a project. With no project filter, the Total row equals the Income Statement for the same period and cost centre.'),
                __('Not assigned includes POS, payroll, depreciation, payments, year-end closing, the Zoho history and anything posted before projects existed.'),
                __('Bill lines matched to goods receipts post their cost to GRNI and Inventory, so that cost has no project. The count above shows how many tagged bill lines are affected.'),
                __('Stock bought for a project stays in Inventory until it is sold; it is not a project cost until then.'),
                __('Credit notes post their revenue reduction to account 4100, even when the invoice used another revenue account. Their cost of sales uses the product\'s current purchase price.'),
                __('A reversal cancels its entry only when both are dated inside the period.'),
                __('Budget by project is not available yet: budget lines have no project.'),
            ],
        ];
    }

    private function withProfit(array $row): array
    {
        $row['gross_profit'] = round($row['revenue'] - $row['cost_of_sales'], 2);
        $row['gross_margin'] = abs($row['revenue']) >= 0.005 ? round($row['gross_profit'] / $row['revenue'] * 100, 1) : null;
        $row['net_profit'] = round($row['gross_profit'] + $row['other_income'] - $row['operating_expenses'] - $row['finance_costs'] - $row['tax'], 2);

        return $row;
    }

    /** Distinct posted bill lines with a project and an active goods-receipt match, billed in the period. */
    private function grniMatchedLines(array $filters): int
    {
        return (int) DB::table('goods_receipt_bill_matches as m')
            ->join('purchase_invoice_items as i', 'i.id', '=', 'm.purchase_invoice_item_id')
            ->join('purchase_invoices as b', 'b.id', '=', 'm.purchase_invoice_id')
            ->where('m.created_by', creatorId())->where('b.created_by', creatorId())->where('m.status', 'active')
            ->whereNotNull('i.project_id')
            ->whereNotIn('b.status', ['draft', 'cancelled'])
            ->whereBetween('b.invoice_date', [$filters['from_date'], $filters['to_date']])
            ->when(ctype_digit($filters['project'] ?? ''), fn ($q) => $q->where('i.project_id', (int) $filters['project']))
            ->distinct()->count('i.id');
    }
}
