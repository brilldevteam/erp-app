<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'       => 'required|string|max:255',
            'email'      => 'required|email|max:255',
            'phone'      => 'nullable|string|max:20',
            'date'       => 'required|date|after_or_equal:today',
            'start_time' => 'required|date_format:H:i,H:i:s',
            'end_time'   => 'required|date_format:H:i,H:i:s|after:start_time',
            'questions'  => 'nullable|array|max:100',
            'questions.*' => 'nullable|string|max:2000',
        ];
    }

    public function messages(): array
    {
        return [
            'name.required'       => __('Name is required.'),
            'email.required'      => __('Email is required.'),
            'email.email'         => __('Please enter a valid email address.'),
            'date.required'       => __('Date is required.'),
            'date.after_or_equal' => __('Date must be today or a future date.'),
            'start_time.required' => __('Please choose a time slot.'),
            'end_time.required'   => __('End time is required.'),
            'end_time.after'      => __('Please choose a valid time slot.'),
        ];
    }
}
