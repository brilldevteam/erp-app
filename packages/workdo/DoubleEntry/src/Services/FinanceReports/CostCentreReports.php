<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\CostCentre;
use Workdo\Account\Services\CostCentres;

class CostCentreReports
{
    private const GROUPS = [
        'revenue' => 'Revenue',
        'cost_of_sales' => 'Cost of Sales',
        'operating_expenses' => 'Operating Expenses',
        'other_income' => 'Other Income',
        'finance_costs' => 'Finance Costs',
        'tax' => 'Tax',
    ];

    public function __construct(private LedgerHelper $ledger)
    {
    }

    public function profitLossByCostCentre(array $filters): array
    {
        [$accounts, $amounts, $centres] = $this->data($filters);
        $keys = array_keys($centres);
        $keys[] = 'none';
        $allKeys = [...$keys, 'total'];
        $rows = [];
        $matrix = count($centres) <= 8;

        if ($matrix) {
            foreach (self::GROUPS as $group => $label) {
                $ids = array_keys(array_filter($accounts, fn ($account) => $this->ledger->incomeGroup($account) === $group));
                if (!$ids) {
                    continue;
                }
                $rows[] = ['account' => __($label), '_style' => 'section'];
                foreach ($ids as $id) {
                    $row = ['account' => $accounts[$id]['label'], 'level' => 1, '_drill' => []];
                    $this->fillAmounts($row, [$id], $keys, $amounts, $filters);
                    if (array_filter(array_intersect_key($row, array_flip($allKeys)), fn ($amount) => abs($amount) >= 0.005)) {
                        $rows[] = $row;
                    }
                }
                $subtotal = ['account' => __('Total').' '.__($label), '_style' => 'subtotal', '_drill' => []];
                $this->fillAmounts($subtotal, $ids, $keys, $amounts, $filters);
                $rows[] = $subtotal;
            }
            $netRow = ['account' => __('Net Profit'), '_style' => 'total', '_drill' => []];
            $this->fillAmounts($netRow, array_keys($accounts), $keys, $amounts, $filters);
            $rows[] = $netRow;
            $columns = [['key' => 'account', 'label' => __('Account'), 'type' => 'text']];
            foreach ($centres as $key => $label) {
                $columns[] = ['key' => $key, 'label' => $label, 'type' => 'money'];
            }
            $columns[] = ['key' => 'none', 'label' => __('Not assigned'), 'type' => 'money'];
            $columns[] = ['key' => 'total', 'label' => __('Total'), 'type' => 'money'];
        } else {
            $columns = [
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'amount', 'label' => __('Amount'), 'type' => 'money'],
            ];
            foreach ($allKeys as $key) {
                $rows[] = ['account' => $key === 'total' ? __('Total') : ($centres[$key] ?? __('Not assigned')), '_style' => 'section'];
                $net = 0.0;
                $netIds = [];
                foreach (self::GROUPS as $group => $label) {
                    $ids = array_keys(array_filter($accounts, fn ($account) => $this->ledger->incomeGroup($account) === $group));
                    foreach ($ids as $id) {
                        $amount = $this->amount($amounts, $id, $key);
                        if (abs($amount) < 0.005) {
                            continue;
                        }
                        $rows[] = ['account' => $accounts[$id]['label'], 'amount' => $amount, 'level' => 1,
                            '_drill' => ['amount' => $this->drill([$id], $filters, $key)]];
                        $net += $amount;
                        $netIds[] = $id;
                    }
                }
                $rows[] = ['account' => __('Net Profit'), 'amount' => round($net, 2), '_style' => 'total',
                    '_drill' => ['amount' => $this->drill($netIds, $filters, $key)]];
            }
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [],
            'notes' => [__('Only income and expense journal lines carry a cost centre. Existing and other-module postings may be Not assigned.')],
        ];
    }

    public function costCentreMovements(array $filters): array
    {
        [$accounts, $amounts, $centres] = $this->data($filters);
        $filter = CostCentres::filter(($filters['cost_centre'] ?? '') === '' ? 'none' : $filters['cost_centre']);
        $key = $filter->id ? 'cc_'.$filter->id : $filter->value();
        $label = $filter->invalid ? __('Unavailable cost centre') : ($centres[$key] ?? __('Not assigned'));
        $rows = [];
        $debit = $credit = 0.0;
        foreach ($accounts as $id => $account) {
            $totals = $amounts[$id][$key] ?? ['debit' => 0, 'credit' => 0];
            if (abs($totals['debit']) < 0.005 && abs($totals['credit']) < 0.005) {
                continue;
            }
            $debit += $totals['debit'];
            $credit += $totals['credit'];
            $rows[] = ['account' => $account['label'], 'debit' => round($totals['debit'], 2),
                'credit' => round($totals['credit'], 2), 'net' => round($totals['debit'] - $totals['credit'], 2),
                '_drill' => ['debit' => $this->drill([$id], $filters, $key, 'debit'),
                    'credit' => $this->drill([$id], $filters, $key, 'credit'),
                    'net' => DrillDown::ledger([$id], $filters['from_date'], $filters['to_date'], 1, 'net', $key === 'none' ? 'none' : substr($key, 3), $filters['project'] ?? null)]];
        }
        $rows[] = ['account' => __('Total'), 'debit' => round($debit, 2), 'credit' => round($credit, 2),
            'net' => round($debit - $credit, 2), '_style' => 'total'];

        return [
            'columns' => [
                ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
                ['key' => 'debit', 'label' => __('Debit'), 'type' => 'money'],
                ['key' => 'credit', 'label' => __('Credit'), 'type' => 'money'],
                ['key' => 'net', 'label' => __('Net'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'notes' => [$label, __('This is not a trial balance. Only income and expense lines carry a cost centre, so debits and credits do not balance.')],
        ];
    }

    private function data(array $filters): array
    {
        $accounts = array_filter($this->ledger->accounts(), fn ($account) => $this->ledger->incomeGroup($account) !== null);
        $rows = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$filters['from_date'], $filters['to_date']])
            ->whereIn('i.account_id', array_keys($accounts) ?: [0])
            ->when(($filters['project'] ?? '') === 'none', fn ($q) => $q->whereNull('i.project_id'))
            ->when(ctype_digit($filters['project'] ?? ''), fn ($q) => $q->where('i.project_id', (int) $filters['project']))
            ->groupBy('i.account_id', 'i.cost_centre_id')
            ->selectRaw('i.account_id, i.cost_centre_id, SUM(i.debit_amount) as debit, SUM(i.credit_amount) as credit')
            ->get();
        $amounts = [];
        $centreIds = [];
        foreach ($rows as $row) {
            $key = $row->cost_centre_id === null ? 'none' : 'cc_'.(int) $row->cost_centre_id;
            $amounts[(int) $row->account_id][$key] = ['debit' => (float) $row->debit, 'credit' => (float) $row->credit];
            if ($row->cost_centre_id !== null) {
                $centreIds[] = (int) $row->cost_centre_id;
            }
        }
        $centres = CostCentre::forCompany()->whereIn('id', array_unique($centreIds))->orderBy('code')->get()
            ->mapWithKeys(fn ($centre) => ['cc_'.$centre->id => $centre->code.' - '.$centre->name.($centre->is_active ? '' : ' ('.__('Inactive').')')])->all();

        return [$accounts, $amounts, $centres];
    }

    private function amount(array $amounts, int $accountId, string $key): float
    {
        $totals = $key === 'total'
            ? array_reduce($amounts[$accountId] ?? [], fn ($carry, $row) => ['debit' => $carry['debit'] + $row['debit'], 'credit' => $carry['credit'] + $row['credit']], ['debit' => 0, 'credit' => 0])
            : ($amounts[$accountId][$key] ?? ['debit' => 0, 'credit' => 0]);

        return round($totals['credit'] - $totals['debit'], 2);
    }

    private function fillAmounts(array &$row, array $ids, array $keys, array $amounts, array $filters): void
    {
        foreach ([...$keys, 'total'] as $key) {
            $row[$key] = round(array_sum(array_map(fn ($id) => $this->amount($amounts, $id, $key), $ids)), 2);
            if (abs($row[$key]) >= 0.005) {
                $row['_drill'][$key] = $this->drill($ids, $filters, $key);
            }
        }
    }

    private function drill(array $ids, array $filters, string $key, string $side = 'net'): ?array
    {
        return DrillDown::ledger($ids, $filters['from_date'], $filters['to_date'], -1, $side,
            $key === 'total' ? null : ($key === 'none' ? 'none' : substr($key, 3)), $filters['project'] ?? null);
    }
}
