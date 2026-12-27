<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PerformanceReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'review_date' => ['required', 'date', Rule::unique('hra_performance_reviews', 'review_date')
                ->where('employee_id', (int) $this->route('employee'))->where('period_label', (string) $this->input('period_label', ''))],
            'period_label' => ['nullable', 'string', 'max:50'],
            'score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'rating' => ['nullable', 'string', 'max:50'],
            'comments' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return ['review_date.unique' => __('A review already exists for this date and period.')];
    }
}
