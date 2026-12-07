<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SearchAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'appointment_number' => 'required|string',
            'email'              => 'required|email',
        ];
    }

    public function messages(): array
    {
        return [
            'appointment_number.required' => __('Appointment number is required.'),
            'email.required'              => __('Email is required.'),
            'email.email'                 => __('Please enter a valid email address.'),
        ];
    }
}
