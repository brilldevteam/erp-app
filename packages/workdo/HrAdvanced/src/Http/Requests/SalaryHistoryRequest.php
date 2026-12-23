<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SalaryHistoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $money = ['nullable', 'numeric', 'min:0', 'max:9999999999'];

        return [
            'effective_date' => ['required', 'date', Rule::unique('hra_salary_history', 'effective_date')->where('employee_id', (int) $this->route('employee'))],
            'basic_salary' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'accommodation_allowance' => $money,
            'transport_allowance' => $money,
            'other_allowance' => $money,
            'mobile_allowance' => $money,
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function messages(): array
    {
        return ['effective_date.unique' => __('A salary record already exists for this date.')];
    }
}
