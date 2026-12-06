<?php

namespace Workdo\Hrm\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'shift_name' => 'required|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'break_start_time' => 'required|date_format:H:i',
            'break_end_time' => 'required|date_format:H:i',
            'is_night_shift' => 'boolean',
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            foreach (['start_time', 'end_time', 'break_start_time', 'break_end_time', 'is_night_shift'] as $field) {
                if ($validator->errors()->has($field)) {
                    return;
                }
            }

            $minutes = static function (string $time): int {
                [$hours, $minutes] = array_map('intval', explode(':', $time));
                return $hours * 60 + $minutes;
            };

            $start = $minutes($this->input('start_time'));
            $end = $minutes($this->input('end_time'));
            $breakStart = $minutes($this->input('break_start_time'));
            $breakEnd = $minutes($this->input('break_end_time'));

            if ($end < $start && $this->boolean('is_night_shift')) {
                $end += 24 * 60;
                if ($breakStart < $start) {
                    $breakStart += 24 * 60;
                }
                if ($breakEnd < $start) {
                    $breakEnd += 24 * 60;
                }
            }

            if ($end <= $start) {
                $validator->errors()->add('end_time', __('Shift end time must be after shift start time. For an overnight shift, enable Night Shift.'));
                return;
            }

            if ($breakStart <= $start || $breakStart >= $end) {
                $validator->errors()->add('break_start_time', __('Break start time must be between shift start time and shift end time.'));
            }
            if ($breakEnd <= $start || $breakEnd >= $end) {
                $validator->errors()->add('break_end_time', __('Break end time must be between shift start time and shift end time.'));
            }
            if ($breakEnd <= $breakStart) {
                $validator->errors()->add('break_end_time', __('Break end time must be after break start time.'));
            }
        }];
    }
}
