<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Save (PUT) or submit (POST submit) the request section of an existing form. */
class FormUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'data' => ['nullable', 'array'],
            'data.request' => ['nullable', 'array'],
            'signature_data' => ['nullable', 'string', 'max:500000'],
            'use_stored_signature' => ['nullable', 'boolean'],
        ];
    }
}
