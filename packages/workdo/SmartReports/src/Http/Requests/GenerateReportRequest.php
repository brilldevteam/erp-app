<?php

namespace Workdo\SmartReports\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $route = $this->route()?->getName();
        $dateOptional = in_array($route, [
            'smart-reports.product-stock.generate',
            'smart-reports.project-progress.generate',
            'smart-reports.deal-pipeline.generate',
        ]);

        return [
            'start_date'       => ($dateOptional ? 'nullable' : 'required') . '|date',
            'end_date'         => ($dateOptional ? 'nullable' : 'required') . '|date|after_or_equal:start_date',
            'employee_ids'     => 'nullable|array',
            'employee_ids.*'   => 'integer',
            'department_ids'   => 'nullable|array',
            'department_ids.*' => 'integer',
            'status'           => 'nullable|array',
            'status.*'         => 'string|max:50',
            'type'             => 'nullable|array',
            'type.*'           => 'in:product,part,service',
            'stock_status'     => 'nullable|in:in_stock,out_of_stock',
            'category_ids'     => 'nullable|array',
            'category_ids.*'   => 'integer',
            'branch_ids'       => 'nullable|array',
            'branch_ids.*'     => 'integer',
            'payroll_id'       => 'nullable|integer',
            'leave_type_ids'   => 'nullable|array',
            'leave_type_ids.*' => 'integer',
            'customer_ids'     => 'nullable|array',
            'customer_ids.*'   => 'integer',
            'vendor_ids'       => 'nullable|array',
            'vendor_ids.*'     => 'integer',
            'warehouse_ids'    => 'nullable|array',
            'warehouse_ids.*'  => 'integer',
            'export_type'      => 'required|in:pdf,excel,view',
            'project_ids'      => 'nullable|array',
            'project_ids.*'    => 'integer',
            'pipeline_ids'     => 'nullable|array',
            'pipeline_ids.*'   => 'integer',
            'stage_ids'        => 'nullable|array',
            'stage_ids.*'      => 'integer',
            'client_ids'       => 'nullable|array',
            'client_ids.*'     => 'integer',
        ];
    }
}
