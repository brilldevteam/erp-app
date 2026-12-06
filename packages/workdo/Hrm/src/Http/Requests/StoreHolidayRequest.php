<?php

namespace Workdo\Hrm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreHolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'start_date' => [
                'required',
                'date',
                Rule::unique('holidays')->where(function ($query) {
                    return $query->where('created_by', creatorId());
                })
            ],
            'end_date' => 'required|date|after_or_equal:start_date',
            'holiday_type_id' => 'required|integer|exists:holiday_types,id',
            'description' => 'required|string',
            'is_paid' => 'boolean', 
        ];
    }

    public function messages(): array
    {
        return [
            'start_date.unique' => __('A holiday already exists for this date.'),
        ];
    }
}