<?php

namespace Workdo\Hrm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAttendanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => 'required|integer|exists:users,id',
            'date' => 'required|date_format:Y-m-d',
            'clock_in' => 'required|date_format:H:i',
            'clock_out' => 'required|date_format:H:i',
            'notes' => 'nullable|string'
        ];
    }

    public function messages(): array
    {
        return [
            'employee_id.required' => 'Employee is required',
            'employee_id.exists' => 'Selected employee does not exist',
            'date.required' => 'Date is required',
            'date.date_format' => 'Date format must be Y-m-d',
            'clock_in.required' => 'Clock in time is required',
            'clock_in.date_format' => 'Clock in must be in format HH:mm',
            'clock_out.required' => 'Clock out time is required',
            'clock_out.date_format' => 'Clock out must be in format HH:mm',
        ];
    }
}
