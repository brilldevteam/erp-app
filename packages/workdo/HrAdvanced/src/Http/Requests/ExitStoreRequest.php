<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Workdo\HrAdvanced\Models\HrExitCase;

/** Create (POST) or edit (PUT, draft cases only) an exit case. Permission is checked in the controller. */
class ExitStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['nullable', 'integer'],
            'exit_type' => ['nullable', 'in:' . implode(',', HrExitCase::TYPES)],
            'residence_outcome' => ['nullable', 'in:' . implode(',', HrExitCase::OUTCOMES)],
            'request_date' => ['nullable', 'date'],
            'last_working_day' => ['nullable', 'date'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'destination' => ['nullable', 'string', 'max:150'],
            'airport_id' => ['nullable', 'integer'],
            'hr_notes' => ['nullable', 'string', 'max:2000'],
            'resignation_id' => ['nullable', 'integer'],
            'termination_id' => ['nullable', 'integer'],
            'create_form' => ['nullable', 'boolean'],
            'submit' => ['nullable', 'boolean'],
            'signature_data' => ['nullable', 'string', 'max:500000'],
            'use_stored_signature' => ['nullable', 'boolean'],
        ];
    }
}
