<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCallbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date'       => 'required|date|after_or_equal:today',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time'   => 'required|date_format:H:i,H:i:s|after:start_time',
            'reason'     => 'required|string|max:2000',
        ];
    }

    public function messages(): array
    {
        return [
            'date.required'       => __('Date is required.'),
            'date.after_or_equal' => __('Date must be today or a future date.'),
            'start_time.required' => __('Start time is required.'),
            'end_time.required'   => __('End time is required.'),
            'end_time.after'      => __('Please choose a valid time slot.'),
            'reason.required'     => __('Reason is required.'),
        ];
    }
}
