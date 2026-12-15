<?php

namespace Workdo\DoubleEntry\Services\FinanceReports;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The finance reports (Shakir's reporting list, phase 1).
 *
 * Every report returns the same shape so one page, one print view and one Excel export serve all:
 * [
 *   'title' => string, 'period' => string,
 *   'columns' => [['key' => string, 'label' => string, 'type' => text|money|number|percent|date]],
 *   'rows' => [[<key> => value, '_style' => null|section|subtotal|total|warning, 'level' => indent,
 *              '_type' => column type for this row only, '_link' => [<key> => url], '_drill' => [<key> => see DrillDown]]],
 *   'summary' => [['label' => string, 'value' => mixed, 'type' => money|number|text, '_drill' => see DrillDown]],
 *   'notes' => [string],
 * ]
 */
class FinanceReportRegistry
{
    public static function sections(): array
    {
        return [
            'statements' => __('Financial Statements'),
            'payables' => __('Accounts Payable'),
            'receivables' => __('Accounts Receivable'),
            'cash' => __('Cash and Bank'),
            'assets_inventory' => __('Fixed Assets and Inventory'),
            'controls' => __('Controls and Audit'),
        ];
    }

    /** filters: period = from/to dates, as_of = one date, none = current figures. */
    public static function definitions(): array
    {
        return [
            'management-summary' => ['section' => 'statements', 'title' => __('Management Summary'), 'filters' => 'period', 'handler' => [ManagementReports::class, 'managementSummary']],
            'income-statement-comparative' => ['section' => 'statements', 'title' => __('Income Statement (Comparative)'), 'filters' => 'period', 'handler' => [StatementReports::class, 'incomeStatementComparative']],
            'cash-flow-indirect' => ['section' => 'statements', 'title' => __('Cash Flow Statement (Indirect Method)'), 'filters' => 'period', 'handler' => [StatementReports::class, 'cashFlowIndirect']],
            'changes-in-equity' => ['section' => 'statements', 'title' => __('Statement of Changes in Equity'), 'filters' => 'period', 'handler' => [StatementReports::class, 'changesInEquity']],

            'ap-aging' => ['section' => 'payables', 'title' => __('AP Aging'), 'filters' => 'as_of', 'handler' => [PayableReports::class, 'aging']],
            'payment-run' => ['section' => 'payables', 'title' => __('Payment Run'), 'filters' => 'none', 'handler' => [PayableReports::class, 'paymentRun']],
            'ap-reconciliation' => ['section' => 'payables', 'title' => __('AP Subledger to GL Reconciliation'), 'filters' => 'none', 'handler' => [PayableReports::class, 'reconciliation']],
            'payments-made' => ['section' => 'payables', 'title' => __('Payments Made Register'), 'filters' => 'period', 'handler' => [PayableReports::class, 'paymentsMade']],
            'open-purchase-orders' => ['section' => 'payables', 'title' => __('Open Purchase Orders'), 'filters' => 'none', 'handler' => [PayableReports::class, 'openPurchaseOrders']],
            'duplicate-bills' => ['section' => 'payables', 'title' => __('Duplicate Bill Check'), 'filters' => 'period', 'handler' => [PayableReports::class, 'duplicateBills']],

            'ar-reconciliation' => ['section' => 'receivables', 'title' => __('AR Subledger to GL Reconciliation'), 'filters' => 'none', 'handler' => [ReceivableReports::class, 'reconciliation']],
            'sales-register' => ['section' => 'receivables', 'title' => __('Sales Invoice Register'), 'filters' => 'period', 'handler' => [ReceivableReports::class, 'salesRegister']],
            'credit-notes-register' => ['section' => 'receivables', 'title' => __('Credit Notes Register'), 'filters' => 'period', 'handler' => [ReceivableReports::class, 'creditNotesRegister']],
            'collections' => ['section' => 'receivables', 'title' => __('Collections by Customer'), 'filters' => 'period', 'handler' => [ReceivableReports::class, 'collections']],
            'dso' => ['section' => 'receivables', 'title' => __('Days Sales Outstanding (DSO)'), 'filters' => 'as_of', 'handler' => [ReceivableReports::class, 'dso']],

            'cash-position' => ['section' => 'cash', 'title' => __('Cash Position'), 'filters' => 'as_of', 'handler' => [CashReports::class, 'cashPosition']],
            'bank-reconciliation' => ['section' => 'cash', 'title' => __('Bank Reconciliation'), 'filters' => 'as_of', 'handler' => [CashReports::class, 'bankReconciliation']],
            'petty-cash-by-employee' => ['section' => 'cash', 'title' => __('Petty Cash by Employee'), 'filters' => 'period', 'handler' => [CashReports::class, 'pettyCashByEmployee']],

            'depreciation-schedule' => ['section' => 'assets_inventory', 'title' => __('Depreciation Schedule'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'depreciationSchedule']],
            'asset-movement' => ['section' => 'assets_inventory', 'title' => __('Fixed Asset Movement'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'assetMovement']],
            'asset-disposals' => ['section' => 'assets_inventory', 'title' => __('Asset Disposals'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'assetDisposals']],
            'inventory-valuation' => ['section' => 'assets_inventory', 'title' => __('Inventory Valuation'), 'filters' => 'none', 'handler' => [AssetInventoryReports::class, 'inventoryValuation']],
            'inventory-reconciliation' => ['section' => 'assets_inventory', 'title' => __('Inventory to GL Reconciliation'), 'filters' => 'none', 'handler' => [AssetInventoryReports::class, 'inventoryReconciliation']],
            'slow-moving-stock' => ['section' => 'assets_inventory', 'title' => __('Slow-Moving Stock'), 'filters' => 'as_of', 'handler' => [AssetInventoryReports::class, 'slowMovingStock']],
            'gross-margin-by-product' => ['section' => 'assets_inventory', 'title' => __('Gross Margin by Product'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'grossMarginByProduct']],

            'reconciliation-summary' => ['section' => 'controls', 'title' => __('Subledger to GL Summary'), 'filters' => 'none', 'handler' => [ManagementReports::class, 'reconciliationSummary']],
            'unposted-documents' => ['section' => 'controls', 'title' => __('Unposted and Draft Documents'), 'filters' => 'as_of', 'handler' => [ControlReports::class, 'unpostedDocuments']],
            'user-access' => ['section' => 'controls', 'title' => __('User Access and Roles'), 'filters' => 'none', 'handler' => [ControlReports::class, 'userAccess']],
        ];
    }

    /** Menu list for the page: key, title, section, filters (no handlers). */
    public static function catalogue(): array
    {
        $sections = self::sections();
        $list = [];
        foreach (self::definitions() as $key => $definition) {
            $list[] = [
                'key' => $key,
                'title' => $definition['title'],
                'section' => $definition['section'],
                'section_label' => $sections[$definition['section']],
                'filters' => $definition['filters'],
            ];
        }

        return $list;
    }

    public static function exists(string $key): bool
    {
        return array_key_exists($key, self::definitions());
    }

    /** Validated filters with defaults: this calendar year, or today for "as of" reports. */
    public static function filters(string $key, array $input): array
    {
        $type = self::definitions()[$key]['filters'];
        $year = now()->year;

        if ($type === 'period') {
            $from = $input['from_date'] ?? null ?: "$year-01-01";
            $to = $input['to_date'] ?? null ?: "$year-12-31";
            $from = self::date($from, 'from_date');
            $to = self::date($to, 'to_date');
            if ($to < $from) {
                throw ValidationException::withMessages(['to_date' => __('The to date must be on or after the from date.')]);
            }

            return ['from_date' => $from, 'to_date' => $to];
        }

        if ($type === 'as_of') {
            return ['as_of_date' => self::date($input['as_of_date'] ?? null ?: now()->toDateString(), 'as_of_date')];
        }

        return [];
    }

    public static function run(string $key, array $filters): array
    {
        $definition = self::definitions()[$key];
        [$class, $method] = $definition['handler'];
        $report = app($class)->{$method}($filters);
        // Minus zero would be shown as "-0.00".
        array_walk_recursive($report, function (&$value) {
            $value = $value === 0.0 ? 0.0 : $value;
        });

        return $report + [
            'key' => $key,
            'title' => $definition['title'],
            'period' => self::periodLabel($filters),
            'filters' => $filters,
            'summary' => [],
            'notes' => [],
        ];
    }

    public static function periodLabel(array $filters): string
    {
        if (isset($filters['from_date'], $filters['to_date'])) {
            return $filters['from_date'].' '.__('to').' '.$filters['to_date'];
        }
        if (isset($filters['as_of_date'])) {
            return __('As of').' '.$filters['as_of_date'];
        }

        return __('Current figures as of').' '.now()->toDateString();
    }

    private static function date(string $value, string $field): string
    {
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => __('Enter a valid date.')]);
        }
    }
}
