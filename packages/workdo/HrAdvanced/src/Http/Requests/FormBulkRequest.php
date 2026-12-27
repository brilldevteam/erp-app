<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Services\Forms\FormPdfService;

/** Bulk download: forms of one employee and/or a date range, or a list of ids. At most 50 per call. */
class FormBulkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'format' => ['nullable', Rule::in(['pdf', 'zip'])],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('created_by', creatorId())],
            'template' => ['nullable', 'string', 'max:40'],
            'status' => ['nullable', Rule::in(\Workdo\HrAdvanced\Models\HrFormRequest::STATUSES)],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'ids' => ['nullable', 'array', 'max:' . FormPdfService::BULK_MAX],
            'ids.*' => ['integer'],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if (!$this->filled('employee_id') && !$this->filled('date_from') && !$this->filled('date_to') && !$this->filled('ids')) {
                $validator->errors()->add('employee_id', __('Choose an employee, a date range or the forms to download.'));
            }
        }];
    }
}
