<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAppointmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'appointment_name' => 'required|string|max:255',
            'appointment_type' => 'required|string',
            'week_day'         => 'required|array',
            'duration'         => 'required|integer|min:1|max:1440',
            'phone_enabled'    => 'boolean',
            'question_ids'     => 'array',
            'question_ids.*'   => Rule::exists('questions', 'id')->where('created_by', creatorId()),
            'enabled'          => 'boolean',
        ];
    }
}
