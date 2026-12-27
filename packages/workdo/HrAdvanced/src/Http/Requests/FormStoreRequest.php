<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** New form request (draft, or draft + submit in one call). Field values are cleaned by FormSchema; ids are re-checked in the controller. */
class FormStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'template' => ['required', 'string', 'max:40', Rule::exists('hra_form_templates', 'code')->where('created_by', creatorId())],
            'employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('created_by', creatorId())],
            'data' => ['nullable', 'array'],
            'data.request' => ['nullable', 'array'],
            'submit' => ['nullable', 'boolean'],
            'signature_data' => ['nullable', 'string', 'max:500000'],
            'use_stored_signature' => ['nullable', 'boolean'],
        ];
    }
}
