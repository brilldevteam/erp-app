<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Assets\Services\FixedAssetRegisterService;

/** One-page views for management: the key figures, and every subledger against the books. */
class ManagementReports
{
    /** Expense accounts are recognised by name because companies number their accounts differently. */
    private const STAFF_COST = '/salar|wage|payroll|staff|employee|gratuity|end of service|annual leave|leave pay|air passage|commission/i';
    private const DEPRECIATION = '/depreciation|amorti[sz]ation/i';
    private const WORK_IN_PROGRESS = '/capital\s*work|work(ing)?\s*(in\s*)?progress|under construction/i';

    private const ISSUED_STATUSES = ['posted', 'partial', 'overdue', 'paid'];

    public function __construct(
        private LedgerHelper $ledger,
        private PayableReports $payables,
        private ReceivableReports $receivables,
        private AssetInventoryReports $assetsInventory,
        private FixedAssetRegisterService $register,
    ) {
    }

    /** Revenue, margin, EBITDA, costs, cash, DSO, DPO and staff cost on one page. */
    public function managementSummary(array $filters): array
    {
        $periods = LedgerHelper::comparisonPeriods($filters['from_date'], $filters['to_date']);
        unset($periods['prior_ytd']);

        $groups = ['revenue' => [], 'cost_of_sales' => [], 'operating_expenses' => []];
        $staff = [];
        $depreciation = [];
        foreach ($this->ledger->accounts() as $id => $account) {
            $group = $this->ledger->incomeGroup($account);
            if (isset($groups[$group])) {
                $groups[$group][] = $id;
            }
            if ($account['category'] !== 'expenses') {
                continue;
            }
            if (preg_match(self::DEPRECIATION, $account['name'])) {
                // Only what was deducted to reach operating profit is added back.
                if (isset($groups[$group])) {
                    $depreciation[] = $id;
                }
            } elseif (preg_match(self::STAFF_COST, $account['name'])) {
                $staff[] = $id;
            }
        }
        $operating = array_merge($groups['revenue'], $groups['cost_of_sales'], $groups['operating_expenses']);
        $cash = $this->ledger->idsWhere(fn ($account) => $account['is_cash']);
        $receivable = $this->ledger->accountByCode(LedgerHelper::AR_CONTROL_CODE);
        $payable = $this->ledger->accountByCode(LedgerHelper::AP_CONTROL_CODE);

        $values = [];
        $drills = [];
        foreach ($periods as $name => [$from, $to]) {
            $movements = $this->ledger->movements($from, $to);
            $balances = $this->ledger->balancesAsOf($to);
            $sum = fn (array $ids, int $sign = 1) => $sign * array_sum(array_map(fn ($id) => $movements[$id] ?? 0, $ids));
            $drill = fn (array $ids, int $sign = 1) => DrillDown::ledger($ids, $from, $to, $sign);

            // A period still running counts only the days up to today, so DSO and DPO are not stretched.
            $lastDay = min($to, now()->toDateString());
            $days = $lastDay >= $from ? (int) Carbon::parse($from)->diffInDays(Carbon::parse($lastDay)) + 1 : 0;
            $sales = $this->issued('sales_invoices', $from, $to);
            $purchases = $this->issued('purchase_invoices', $from, $to);
            $receivableBalance = $receivable ? $balances[$receivable['id']] ?? 0 : 0;
            $payableBalance = $payable ? -($balances[$payable['id']] ?? 0) : 0;

            $revenue = $sum($groups['revenue'], -1);
            $gross = $revenue - $sum($groups['cost_of_sales']);
            $profit = $sum($operating, -1);
            $percent = fn (float $value) => $revenue >= 0.005 ? round($value / $revenue * 100, 1) : null;

            $values[$name] = [
                'revenue' => $revenue,
                'cost_of_sales' => $sum($groups['cost_of_sales']),
                'gross' => $gross,
                'gross_percent' => $percent($gross),
                'operating_expenses' => $sum($groups['operating_expenses']),
                'operating_profit' => $profit,
                'depreciation' => $sum($depreciation),
                'ebitda' => $profit + $sum($depreciation),
                'ebitda_percent' => $percent($profit + $sum($depreciation)),
                'staff' => $sum($staff),
                'staff_percent' => $percent($sum($staff)),
                'cash' => array_sum(array_map(fn ($id) => $balances[$id] ?? 0, $cash)),
                'receivable' => $receivableBalance,
                'payable' => $payableBalance,
                'dso' => $receivable && $sales >= 0.005 && $days > 0 ? round($receivableBalance / $sales * $days, 1) : null,
                'dpo' => $payable && $purchases >= 0.005 && $days > 0 ? round($payableBalance / $purchases * $days, 1) : null,
            ];
            $drills[$name] = [
                'revenue' => $drill($groups['revenue'], -1),
                'cost_of_sales' => $drill($groups['cost_of_sales']),
                'gross' => $drill(array_merge($groups['revenue'], $groups['cost_of_sales']), -1),
                'operating_expenses' => $drill($groups['operating_expenses']),
                'operating_profit' => $drill($operating, -1),
                'depreciation' => $drill($depreciation),
                'ebitda' => $drill(array_values(array_diff($operating, $depreciation)), -1),
                'staff' => $drill($staff),
                'cash' => DrillDown::ledger($cash, null, $to),
                'receivable' => $receivable ? DrillDown::ledger([$receivable['id']], null, $to) : null,
                'payable' => $payable ? DrillDown::ledger([$payable['id']], null, $to, -1) : null,
            ];
        }

        $lines = [
            [__('Profitability'), null, 'section'],
            [__('Revenue'), 'revenue', null],
            [__('Cost of Sales'), 'cost_of_sales', null],
            [__('Gross Margin'), 'gross', 'subtotal'],
            [__('Gross Margin %'), 'gross_percent', null],
            [__('Operating Expenses'), 'operating_expenses', null],
            [__('Operating Profit'), 'operating_profit', 'subtotal'],
            [__('Add back depreciation'), 'depreciation', null],
            [__('EBITDA'), 'ebitda', 'total'],
            [__('EBITDA %'), 'ebitda_percent', null],
            [__('People'), null, 'section'],
            [__('Staff Cost'), 'staff', null],
            [__('Staff Cost % of Revenue'), 'staff_percent', null],
            [__('Cash and Working Capital'), null, 'section'],
            [__('Cash and Bank at Period End'), 'cash', null],
            [__('Receivables at Period End'), 'receivable', null],
            [__('Payables at Period End'), 'payable', null],
            [__('DSO (days)'), 'dso', null],
            [__('DPO (days)'), 'dpo', null],
        ];
        $types = ['gross_percent' => 'percent', 'ebitda_percent' => 'percent', 'staff_percent' => 'percent', 'dso' => 'number', 'dpo' => 'number'];
        $rows = [];
        foreach ($lines as [$label, $key, $style]) {
            if ($key === null) {
                $rows[] = ['metric' => $label, '_style' => $style];
                continue;
            }
            $row = ['metric' => $label];
            foreach (array_keys($periods) as $name) {
                $value = $values[$name][$key];
                $row[$name] = $value === null ? __('Not available') : round($value, 2);
            }
            $current = $values['current'][$key];
            $last = $values['prior_year'][$key];
            $row['change'] = $current === null || $last === null ? null : round($current - $last, 2);
            $rows[] = $row + [
                '_style' => $style,
                '_type' => $types[$key] ?? null,
                '_drill' => array_filter(array_map(fn ($drill) => $drill[$key] ?? null, $drills)) ?: null,
            ];
        }

        $hint = fn (string $name) => $periods[$name][0].' - '.$periods[$name][1];
        $now = $values['current'];
        $names = fn (array $ids) => implode(', ', array_map(fn ($id) => $this->ledger->account($id)['label'], $ids)) ?: __('none found');

        return [
            'columns' => [
                ['key' => 'metric', 'label' => __('Key Figure'), 'type' => 'text'],
                ['key' => 'current', 'label' => __('This Period'), 'hint' => $hint('current'), 'type' => 'money'],
                ['key' => 'prior_period', 'label' => __('Prior Period'), 'hint' => $hint('prior_period'), 'type' => 'money'],
                ['key' => 'prior_year', 'label' => __('Same Period Last Year'), 'hint' => $hint('prior_year'), 'type' => 'money'],
                ['key' => 'change', 'label' => __('Change vs Last Year'), 'type' => 'money'],
                ['key' => 'ytd', 'label' => __('Year to Date'), 'hint' => $hint('ytd'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Revenue'), 'value' => round($now['revenue'], 2), 'type' => 'money'],
                ['label' => __('Gross Margin'), 'value' => round($now['gross'], 2), 'type' => 'money'],
                ['label' => __('EBITDA'), 'value' => round($now['ebitda'], 2), 'type' => 'money', 'warning' => $now['ebitda'] < 0],
                ['label' => __('Cash and Bank'), 'value' => round($now['cash'], 2), 'type' => 'money', 'warning' => $now['cash'] < 0],
            ],
            'notes' => [
                __('EBITDA = operating profit plus depreciation. Other income, finance costs and tax are not included.'),
                __('Depreciation accounts used:').' '.$names($depreciation),
                __('Staff cost accounts used:').' '.$names($staff),
                __('DSO = receivables at period end / invoiced sales x days. DPO = payables at period end / bills x days. A period that is still running counts days up to today.'),
                __('"Not available" means there is nothing to divide by, for example no sales in the period.'),
                __('The change of a % line is in percentage points.'),
                __('Only posted journals are counted.'),
            ],
        ];
    }

    /** Every subledger against its accounts in the books, in one view. */
    public function reconciliationSummary(array $filters): array
    {
        $today = now()->toDateString();
        $balances = $this->ledger->balancesAsOf($today);
        $rows = [];
        $add = function (string $area, ?float $subledger, array $accountIds, int $sign, string $basis, ?float $gl = null) use (&$rows, $balances, $today) {
            $gl ??= $accountIds ? round($sign * array_sum(array_map(fn ($id) => $balances[$id] ?? 0, $accountIds)), 2) : null;
            $difference = $subledger === null || $gl === null ? null : round($subledger - $gl, 2);
            $rows[] = [
                'area' => $area,
                'basis' => $basis,
                'subledger' => $subledger === null ? null : round($subledger, 2),
                'accounts' => implode(', ', array_map(fn ($id) => $this->ledger->account($id)['code'], $accountIds)),
                'gl' => $gl,
                'difference' => $difference,
                'status' => match (true) {
                    $difference === null => __('Not available'),
                    abs($difference) < 0.01 => __('Agrees'),
                    default => __('Check'),
                },
                '_style' => $difference !== null && abs($difference) >= 0.01 ? 'warning' : null,
                '_drill' => $accountIds ? ['gl' => DrillDown::ledger($accountIds, null, $today, $sign)] : null,
            ];
        };

        $receivable = $this->ledger->accountByCode(LedgerHelper::AR_CONTROL_CODE);
        $add(__('Accounts Receivable'), $this->receivables->reconciliation([])['summary'][0]['value'], $receivable ? [$receivable['id']] : [], 1,
            __('Open invoices less unapplied credit notes and payments'));

        $payable = $this->ledger->accountByCode(LedgerHelper::AP_CONTROL_CODE);
        $add(__('Accounts Payable'), $this->payables->reconciliation([])['summary'][0]['value'], $payable ? [$payable['id']] : [], -1,
            __('Open bills less unapplied vendor credits and payments'));

        $inventory = $this->ledger->accountByCode(AssetInventoryReports::INVENTORY_CODE);
        $add(__('Inventory'), $this->assetsInventory->stockTotal(), $inventory ? [$inventory['id']] : [], 1,
            __('Quantity on hand x unit cost'));

        // The register shows only a person's own assets without this permission, which cannot be compared with the books.
        $totals = Auth::user()->can('manage-any-assets') && Module_is_active('Assets') ? $this->register->build($today)['totals'] : null;
        $fixedAsset = fn ($account) => $account['category'] === 'assets'
            && ($account['type_code'] === 'FA' || ((int) $account['code'] >= 1600 && (int) $account['code'] <= 1999));
        $accumulated = $this->ledger->idsWhere(fn ($account) => $account['is_accumulated_depreciation']);
        $progress = $this->ledger->idsWhere(fn ($account) => $fixedAsset($account) && !$account['is_accumulated_depreciation'] && preg_match(self::WORK_IN_PROGRESS, $account['name']));
        $cost = array_values(array_diff($this->ledger->idsWhere(fn ($account) => $fixedAsset($account) && !$account['is_accumulated_depreciation']), $progress));
        $add(__('Fixed Assets - Cost'), $totals['cost'] ?? null, $cost, 1, __('Cost of the assets in the Fixed Asset Register'));
        $add(__('Fixed Assets - Accumulated Depreciation'), $totals['accumulated_depreciation'] ?? null, $accumulated, -1, __('Depreciation in the Fixed Asset Register'));
        if ($progress) {
            $add(__('Capital Work in Progress'), null, $progress, 1, __('Kept only in the books, not in the register'));
        }

        [$paid, $posted] = $this->payroll();
        $add(__('Payroll'), $paid, [], 1, __('Net pay of paid payslips against the payroll journals'), $posted);

        $checked = collect($rows)->whereNotNull('difference');
        $open = $checked->filter(fn ($row) => abs($row['difference']) >= 0.01);

        return [
            'columns' => [
                ['key' => 'area', 'label' => __('Area'), 'type' => 'text'],
                ['key' => 'basis', 'label' => __('Subledger Basis'), 'type' => 'text'],
                ['key' => 'subledger', 'label' => __('Subledger'), 'type' => 'money'],
                ['key' => 'accounts', 'label' => __('GL Accounts'), 'type' => 'text'],
                ['key' => 'gl', 'label' => __('GL Balance'), 'type' => 'money'],
                ['key' => 'difference', 'label' => __('Difference'), 'type' => 'money'],
                ['key' => 'status', 'label' => __('Result'), 'type' => 'text'],
            ],
            'rows' => $rows,
            'summary' => [
                ['label' => __('Areas Compared'), 'value' => $checked->count(), 'type' => 'number'],
                ['label' => __('Areas That Agree'), 'value' => $checked->count() - $open->count(), 'type' => 'number'],
                ['label' => __('Areas to Check'), 'value' => $open->count(), 'type' => 'number', 'warning' => $open->isNotEmpty()],
            ],
            'notes' => [
                __('Difference = subledger minus GL. Nothing is adjusted automatically.'),
                __('"Not available" = there is no subledger data to compare, or you do not have permission to see all of it.'),
                __('Open the AR, AP, inventory or fixed asset report for the detail of each line.'),
            ],
        ];
    }

    /** Invoices or bills issued in a period, in company currency. */
    private function issued(string $table, string $from, string $to): float
    {
        return (float) DB::table($table)
            ->where('created_by', creatorId())
            ->whereIn('status', self::ISSUED_STATUSES)
            ->whereBetween('invoice_date', [$from, $to])
            ->sum(DB::raw('COALESCE(base_amount, total_amount)'));
    }

    /** @return array{0:?float,1:?float} net pay of paid payslips, and the payroll journals posted for them */
    private function payroll(): array
    {
        if (!Schema::hasTable('payroll_entries')) {
            return [null, null];
        }
        $paid = DB::table('payroll_entries')->where('created_by', creatorId())->where('status', 'paid');
        $posted = DB::table('journal_entries')->where('created_by', creatorId())->where('status', 'posted')->where('reference_type', 'payroll');
        if (!(clone $paid)->exists() && !(clone $posted)->exists()) {
            return [null, null];
        }

        return [round((float) $paid->sum('net_pay'), 2), round((float) $posted->sum('total_debit'), 2)];
    }
}
