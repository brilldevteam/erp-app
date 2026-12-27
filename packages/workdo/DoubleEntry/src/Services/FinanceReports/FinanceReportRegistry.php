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
            'gratuity-preview' => ['section' => 'statements', 'title' => __('Gratuity Preview (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\GratuityPreview::class, 'preview']],
            'pension-preview' => ['section' => 'statements', 'title' => __('Pension Contribution Preview (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\PensionPreview::class, 'preview']],
            'wps-reconciliation' => ['section' => 'cash', 'title' => __('Payroll to Bank (WPS) Reconciliation (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\WpsReconciliation::class, 'preview']],
            'loan-schedule-preview' => ['section' => 'cash', 'title' => __('Loan Register and Repayment Schedule (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\FinanceLoans::class, 'report']],
            'cwip-preview' => ['section' => 'assets_inventory', 'title' => __('Capital Work in Progress (Provisional)'), 'filters' => 'none', 'handler' => [\Workdo\DoubleEntry\Services\CwipPreview::class, 'report']],
            'credit-limit-preview' => ['section' => 'receivables', 'title' => __('Customers over Credit Limit (Provisional)'), 'filters' => 'none', 'handler' => [\Workdo\DoubleEntry\Services\CreditLimitPreview::class, 'preview']],
            'period-schedules' => ['section' => 'statements', 'title' => __('Accrual and Deferral Schedules (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\PeriodSchedules::class, 'report']],
            'cash-flow-forecast' => ['section' => 'cash', 'title' => __('Cash-Flow Forecast (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\CashFlowForecast::class, 'report']],
            'close-checklist' => ['section' => 'controls', 'title' => __('Month-End Close Checklist (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\CloseChecklist::class, 'report']],
            'group-report-preview' => ['section' => 'statements', 'title' => __('Group Report by Company (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\GroupReporting::class, 'report']],
            'translated-trial-balance' => ['section' => 'statements', 'title' => __('Translated Trial Balance by Company (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\GroupTranslation::class, 'report']],
            'consolidated-financial-position' => ['section' => 'statements', 'title' => __('Consolidated Statement of Financial Position (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\GroupStatements::class, 'position']],
            'consolidated-income-statement' => ['section' => 'statements', 'title' => __('Consolidated Income Statement (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\GroupStatements::class, 'income']],
            'intercompany-balances' => ['section' => 'statements', 'title' => __('Intercompany Balances (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\IntercompanyBalances::class, 'report']],
            'ifrs-statements-preview' => ['section' => 'statements', 'title' => __('IFRS Statements Preview (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\IfrsMapping::class, 'preview']],
            'audit-lead-sheets' => ['section' => 'statements', 'title' => __('Audit Lead Sheets (Provisional)'), 'filters' => 'period', 'handler' => [\Workdo\DoubleEntry\Services\IfrsMapping::class, 'leadSheets']],
            // 'budget' => 'optional': no budget unless the user picks one (B1c); true = newest approved budget by default.
            'income-statement-comparative' => ['section' => 'statements', 'title' => __('Income Statement (Comparative)'), 'filters' => 'period', 'budget' => 'optional', 'projects' => true, 'handler' => [StatementReports::class, 'incomeStatementComparative']],
            'budget-vs-actual' => ['section' => 'statements', 'title' => __('Budget vs Actual'), 'filters' => 'period', 'cost_centres' => true, 'budget' => true, 'handler' => [BudgetReports::class, 'budgetVsActual']],
            'project-profitability' => ['section' => 'statements', 'title' => __('Project Profitability'), 'filters' => 'period', 'cost_centres' => true, 'projects' => true, 'handler' => [ProjectReports::class, 'profitability']],
            'profit-loss-by-cost-centre' => ['section' => 'statements', 'title' => __('Profit & Loss by Cost Centre'), 'filters' => 'period', 'projects' => true, 'handler' => [CostCentreReports::class, 'profitLossByCostCentre']],
            'expenses-by-supplier' => ['section' => 'statements', 'title' => __('Expenses by Supplier'), 'filters' => 'period', 'handler' => [ExpenseReports::class, 'bySupplier']],
            'expense-trend' => ['section' => 'statements', 'title' => __('Expense Trend (12 Months)'), 'filters' => 'as_of', 'handler' => [ExpenseReports::class, 'trend']],
            'payroll-cost-by-department' => ['section' => 'statements', 'title' => __('Payroll Cost by Department'), 'filters' => 'period', 'handler' => [PayrollReports::class, 'costByDepartment']],
            'cost-centre-movements' => ['section' => 'statements', 'title' => __('Cost Centre Movements'), 'filters' => 'period', 'cost_centres' => true, 'projects' => true, 'handler' => [CostCentreReports::class, 'costCentreMovements']],
            'cash-flow-indirect' => ['section' => 'statements', 'title' => __('Cash Flow Statement (Indirect Method)'), 'filters' => 'period', 'handler' => [StatementReports::class, 'cashFlowIndirect']],
            'changes-in-equity' => ['section' => 'statements', 'title' => __('Statement of Changes in Equity'), 'filters' => 'period', 'handler' => [StatementReports::class, 'changesInEquity']],

            'ap-aging' => ['section' => 'payables', 'title' => __('AP Aging'), 'filters' => 'as_of', 'handler' => [PayableReports::class, 'aging']],
            'payment-run' => ['section' => 'payables', 'title' => __('Payment Run'), 'filters' => 'none', 'pay_from' => true, 'handler' => [PayableReports::class, 'paymentRun']],
            'ap-reconciliation' => ['section' => 'payables', 'title' => __('AP Subledger to GL Reconciliation'), 'filters' => 'none', 'handler' => [PayableReports::class, 'reconciliation']],
            'payments-made' => ['section' => 'payables', 'title' => __('Payments Made Register'), 'filters' => 'period', 'currency' => true, 'handler' => [PayableReports::class, 'paymentsMade']],
            'open-purchase-orders' => ['section' => 'payables', 'title' => __('Open Purchase Orders'), 'filters' => 'none', 'handler' => [PayableReports::class, 'openPurchaseOrders']],
            'grni-reconciliation' => ['section' => 'payables', 'title' => __('GRNI Reconciliation (Provisional)'), 'filters' => 'none', 'handler' => [GrniReconciliation::class, 'report']],
            'three-way-match-exceptions' => ['section' => 'payables', 'title' => __('Three-Way Match Exceptions (Provisional)'), 'filters' => 'period', 'handler' => [ThreeWayMatchExceptions::class, 'report']],
            'po-bill-two-way' => ['section' => 'payables', 'title' => __('PO vs Bill Differences (Two-Way)'), 'filters' => 'period', 'handler' => [ProcurementStockChecks::class, 'poBillTwoWay']],
            'duplicate-bills' => ['section' => 'payables', 'title' => __('Duplicate Bill Check'), 'filters' => 'period', 'handler' => [PayableReports::class, 'duplicateBills']],

            'ecl-provision-preview' => ['section' => 'receivables', 'title' => __('Expected Credit Loss Preview (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\ExpectedCreditLoss::class, 'preview']],
            'ar-reconciliation' => ['section' => 'receivables', 'title' => __('AR Subledger to GL Reconciliation'), 'filters' => 'none', 'handler' => [ReceivableReports::class, 'reconciliation']],
            'sales-register' => ['section' => 'receivables', 'title' => __('Sales Invoice Register'), 'filters' => 'period', 'currency' => true, 'handler' => [ReceivableReports::class, 'salesRegister']],
            'sales-by-product-line' => ['section' => 'receivables', 'title' => __('Sales by Product Line'), 'filters' => 'period', 'handler' => [ReceivableReports::class, 'salesByProductLine']],
            'credit-notes-register' => ['section' => 'receivables', 'title' => __('Credit Notes Register'), 'filters' => 'period', 'currency' => true, 'handler' => [ReceivableReports::class, 'creditNotesRegister']],
            'collections' => ['section' => 'receivables', 'title' => __('Collections by Customer'), 'filters' => 'period', 'handler' => [ReceivableReports::class, 'collections']],
            'dso' => ['section' => 'receivables', 'title' => __('Days Sales Outstanding (DSO)'), 'filters' => 'as_of', 'handler' => [ReceivableReports::class, 'dso']],
            'dso-by-customer-group' => ['section' => 'receivables', 'title' => __('DSO by Customer Group'), 'filters' => 'as_of', 'handler' => [ReceivableReports::class, 'dsoByCustomerGroup']],

            'fx-revaluation-preview' => ['section' => 'cash', 'title' => __('FX Revaluation Preview (Provisional)'), 'filters' => 'as_of', 'handler' => [\Workdo\DoubleEntry\Services\FxRevaluation::class, 'preview']],
            'foreign-currency-open-balances' => ['section' => 'cash', 'title' => __('Foreign-Currency Open Balances'), 'filters' => 'none', 'handler' => [RuleReadinessChecks::class, 'foreignCurrencyOpenBalances']],
            'cash-position' => ['section' => 'cash', 'title' => __('Cash Position'), 'filters' => 'as_of', 'handler' => [CashReports::class, 'cashPosition']],
            'bank-reconciliation' => ['section' => 'cash', 'title' => __('Bank Reconciliation'), 'filters' => 'as_of', 'handler' => [CashReports::class, 'bankReconciliation']],
            'petty-cash-by-employee' => ['section' => 'cash', 'title' => __('Petty Cash by Employee'), 'filters' => 'period', 'handler' => [CashReports::class, 'pettyCashByEmployee']],

            'depreciation-schedule' => ['section' => 'assets_inventory', 'title' => __('Depreciation Schedule'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'depreciationSchedule']],
            'depreciation-by-cost-centre' => ['section' => 'assets_inventory', 'title' => __('Depreciation by Cost Centre'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'depreciationByCostCentre']],
            'asset-movement' => ['section' => 'assets_inventory', 'title' => __('Fixed Asset Movement'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'assetMovement']],
            'asset-disposals' => ['section' => 'assets_inventory', 'title' => __('Asset Disposals'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'assetDisposals']],
            'inventory-valuation' => ['section' => 'assets_inventory', 'title' => __('Inventory Valuation'), 'filters' => 'none', 'handler' => [AssetInventoryReports::class, 'inventoryValuation']],
            'inventory-costing-diagnostics' => ['section' => 'assets_inventory', 'title' => __('Inventory Costing Diagnostics (Provisional)'), 'filters' => 'none', 'handler' => [InventoryCostingReports::class, 'diagnostics']],
            'inventory-reconciliation' => ['section' => 'assets_inventory', 'title' => __('Inventory to GL Reconciliation'), 'filters' => 'none', 'handler' => [AssetInventoryReports::class, 'inventoryReconciliation']],
            'slow-moving-stock' => ['section' => 'assets_inventory', 'title' => __('Slow-Moving Stock'), 'filters' => 'as_of', 'handler' => [AssetInventoryReports::class, 'slowMovingStock']],
            'stock-grni-gl-reconciliation' => ['section' => 'assets_inventory', 'title' => __('Stock, GRNI and GL Reconciliation (Provisional)'), 'filters' => 'none', 'handler' => [StockGrniGlReconciliation::class, 'report']],
            'stock-count-variance' => ['section' => 'assets_inventory', 'title' => __('Stock Count Variance'), 'filters' => 'period', 'handler' => [ProcurementStockChecks::class, 'stockCountVariance']],
            'gross-margin-by-product' => ['section' => 'assets_inventory', 'title' => __('Gross Margin by Product'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'grossMarginByProduct']],
            'gross-margin-by-customer' => ['section' => 'assets_inventory', 'title' => __('Gross Margin by Customer'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'grossMarginByCustomer']],
            'gross-margin-by-cost-centre' => ['section' => 'assets_inventory', 'title' => __('Gross Margin by Cost Centre'), 'filters' => 'period', 'handler' => [AssetInventoryReports::class, 'grossMarginByCostCentre']],

            'reconciliation-summary' => ['section' => 'controls', 'title' => __('Subledger to GL Summary'), 'filters' => 'none', 'handler' => [ManagementReports::class, 'reconciliationSummary']],
            'unposted-documents' => ['section' => 'controls', 'title' => __('Unposted and Draft Documents'), 'filters' => 'as_of', 'handler' => [ControlReports::class, 'unpostedDocuments']],
            'data-gaps-pending-rules' => ['section' => 'controls', 'title' => __('Data Gaps Before Pending Rules'), 'filters' => 'none', 'handler' => [RuleReadinessChecks::class, 'dataGaps']],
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
                'cost_centres' => $definition['cost_centres'] ?? false,
                'pay_from' => $definition['pay_from'] ?? false,
                'budget' => $definition['budget'] ?? false,
                'projects' => $definition['projects'] ?? false,
                'currency' => $definition['currency'] ?? false,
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

            return ['from_date' => $from, 'to_date' => $to]
                + (isset(self::definitions()[$key]['cost_centres']) ? ['cost_centre' => is_string($input['cost_centre'] ?? '') ? ($input['cost_centre'] ?? '') : 'invalid'] : [])
                + (isset(self::definitions()[$key]['budget']) ? ['budget' => ctype_digit((string) ($input['budget'] ?? '')) ? (int) $input['budget'] : null] : [])
                + (isset(self::definitions()[$key]['projects']) ? ['project' => ProjectReports::projectFilter($input['project'] ?? '')] : [])
                + (isset(self::definitions()[$key]['currency']) ? ['currency' => CurrencyFilter::value($input['currency'] ?? '')] : []);
        }

        if ($type === 'as_of') {
            return ['as_of_date' => self::date($input['as_of_date'] ?? null ?: now()->toDateString(), 'as_of_date')];
        }

        // Payment Run: optional cash or bank account to pay from (checked against the books in the report).
        if (isset(self::definitions()[$key]['pay_from'])) {
            $payFrom = (string) ($input['pay_from'] ?? '');

            return ['pay_from' => ctype_digit($payFrom) ? (int) $payFrom : null];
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
        if (($note = CurrencyFilter::note($filters['currency'] ?? '')) !== null) {
            $report['notes'] = [$note, ...($report['notes'] ?? [])];
        }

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
