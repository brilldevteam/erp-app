<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CancelScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'reason' => 'required|string|max:2000',
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => __('Reason is required.'),
        ];
    }
}
