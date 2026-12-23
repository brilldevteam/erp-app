<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** An approver's action on a pending step. The engine re-checks that the user may act on this step. */
class FormActRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'request_step_id' => ['required', 'integer'],
            'action' => ['required', Rule::in(['approve', 'reject', 'return'])],
            'comment' => ['nullable', 'string', 'max:2000'],
            'data' => ['nullable', 'array'],
            'signature_data' => ['nullable', 'string', 'max:500000'],
            'use_stored_signature' => ['nullable', 'boolean'],
            'override_reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
