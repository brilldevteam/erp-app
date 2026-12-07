<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAppointmentHoursRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data'               => 'required|array:monday,tuesday,wednesday,thursday,friday,saturday,sunday',
            'data.*.start_time'  => 'nullable|date_format:H:i',
            'data.*.end_time'    => 'nullable|date_format:H:i',
            'data.*.add_day_off' => 'boolean',
        ];
    }
}
