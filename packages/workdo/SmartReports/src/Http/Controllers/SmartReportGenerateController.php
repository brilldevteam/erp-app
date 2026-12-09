<?php

namespace Workdo\SmartReports\Http\Controllers;

use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Workdo\SmartReports\Http\Requests\GenerateReportRequest;
use Workdo\SmartReports\Services\ReportGenerators\AttendanceSummaryGenerator;
use Workdo\SmartReports\Services\ReportGenerators\PayrollSheetGenerator;
use Workdo\SmartReports\Services\ReportGenerators\LeaveReportGenerator;
use Workdo\SmartReports\Services\ReportGenerators\SalesInvoiceReportGenerator;
use Workdo\SmartReports\Services\ReportGenerators\PurchaseInvoiceReportGenerator;
use Workdo\SmartReports\Services\ReportGenerators\DealPipelineReportGenerator;
use Workdo\SmartReports\Services\ReportGenerators\ProductStockReportGenerator;
use Workdo\SmartReports\Services\ReportGenerators\ProjectProgressReportGenerator;

class SmartReportGenerateController extends Controller
{
    // ── Private service helpers ───────────────────────────────────────────────

    private function attendance()        { return new AttendanceSummaryGenerator(); }
    private function payroll()           { return new PayrollSheetGenerator(); }
    private function leave()             { return new LeaveReportGenerator(); }
    private function salesInvoice()      { return new SalesInvoiceReportGenerator(); }
    private function purchaseInvoice()   { return new PurchaseInvoiceReportGenerator(); }
    private function dealPipeline()      { return new DealPipelineReportGenerator(); }
    private function productStock()      { return new ProductStockReportGenerator(); }
    private function projectProgress()   { return new ProjectProgressReportGenerator(); }

    // ── Shared response helpers ───────────────────────────────────────────────

    /** Report => [permission, module it needs]. The data links had no check at all before. */
    public const ACCESS = [
        'attendance'       => ['manage-attendance-reports', 'Hrm'],
        'payroll'          => ['manage-payroll-reports', 'Hrm'],
        'leave'            => ['manage-leave-reports', 'Hrm'],
        'sales-invoice'    => ['manage-sales-invoice-reports', null],
        'purchase-invoice' => ['manage-purchase-invoice-reports', null],
        'deal-pipeline'    => ['manage-deal-pipeline-reports', 'Lead'],
        'product-stock'    => ['manage-product-stock-reports', null],
        'project-progress' => ['manage-project-progress-reports', 'Taskly'],
    ];

    public static function mayOpen(string $report): bool
    {
        [$permission, $module] = self::ACCESS[$report];

        return Auth::user()->can($permission) && (!$module || Module_is_active($module));
    }

    private function denied()
    {
        $report = explode('.', (string) request()->route()?->getName())[1] ?? '';

        return isset(self::ACCESS[$report]) && self::mayOpen($report)
            ? null
            : response()->json(['success' => false, 'message' => __('Permission denied')], 403);
    }

    private function failed(\Throwable $e)
    {
        report($e);

        return response()->json(['success' => false, 'message' => __('The report could not be made.')], 500);
    }

    private function filterOptions($service)
    {
        if ($denied = $this->denied()) {
            return $denied;
        }
        try {
            return response()->json(['success' => true, 'data' => $service->getFilterOptions()]);
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    private function generate($service, array $filters, GenerateReportRequest $request)
    {
        if ($denied = $this->denied()) {
            return $denied;
        }
        try {
            $result = $service->getReportData($filters);
            return response()->json(['success' => true, 'data' => $result]);
        } catch (\Throwable $e) {
            return $this->failed($e);
        }
    }

    // ── Attendance ────────────────────────────────────────────────────────────

    public function getFilterOptions()
    {
        return $this->filterOptions($this->attendance());
    }

    public function generateReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'employee_ids', 'department_ids', 'branch_ids', 'status']);
        return $this->generate($this->attendance(), $filters, $request);
    }

    // ── Payroll ───────────────────────────────────────────────────────────────

    public function getPayrollFilterOptions()
    {
        return $this->filterOptions($this->payroll());
    }

    public function generatePayrollReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'employee_ids', 'department_ids', 'payroll_id']);
        return $this->generate($this->payroll(), $filters, $request);
    }

    // ── Leave ─────────────────────────────────────────────────────────────────

    public function getLeaveFilterOptions()
    {
        return $this->filterOptions($this->leave());
    }

    public function generateLeaveReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'employee_ids', 'department_ids', 'branch_ids', 'status', 'leave_type_ids']);
        return $this->generate($this->leave(), $filters, $request);
    }

    // ── Sales Invoice ─────────────────────────────────────────────────────────

    public function getSalesInvoiceFilterOptions()
    {
        return $this->filterOptions($this->salesInvoice());
    }

    public function generateSalesInvoiceReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'customer_ids', 'warehouse_ids', 'status']);
        return $this->generate($this->salesInvoice(), $filters, $request);
    }

    // ── Purchase Invoice ──────────────────────────────────────────────────────

    public function getPurchaseInvoiceFilterOptions()
    {
        return $this->filterOptions($this->purchaseInvoice());
    }

    public function generatePurchaseInvoiceReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'vendor_ids', 'warehouse_ids', 'status']);
        return $this->generate($this->purchaseInvoice(), $filters, $request);
    }

    // ── Deal Pipeline ─────────────────────────────────────────────────────────

    public function getDealPipelineFilterOptions()
    {
        return $this->filterOptions($this->dealPipeline());
    }

    public function generateDealPipelineReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['pipeline_ids', 'stage_ids', 'status', 'client_ids']);
        return $this->generate($this->dealPipeline(), $filters, $request);
    }

    // ── Product Stock ─────────────────────────────────────────────────────────

    public function getProductStockFilterOptions()
    {
        return $this->filterOptions($this->productStock());
    }

    public function generateProductStockReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['category_ids', 'warehouse_ids', 'type', 'stock_status']);
        return $this->generate($this->productStock(), $filters, $request);
    }

    // ── Project Progress ──────────────────────────────────────────────────────

    public function getProjectProgressFilterOptions()
    {
        return $this->filterOptions($this->projectProgress());
    }

    public function generateProjectProgressReport(GenerateReportRequest $request)
    {
        $filters = $request->only(['start_date', 'end_date', 'status', 'project_ids']);
        return $this->generate($this->projectProgress(), $filters, $request);
    }
}
