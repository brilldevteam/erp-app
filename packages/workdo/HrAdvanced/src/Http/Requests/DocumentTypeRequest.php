<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DocumentTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $ignore = $this->route('documentType');

        return [
            'code' => [$ignore ? 'nullable' : 'required', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/', Rule::unique('hra_document_types', 'code')->where('created_by', creatorId())->ignore($ignore)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_ar' => ['nullable', 'string', 'max:255'],
            'requires_number' => ['nullable', 'boolean'],
            'is_core' => ['nullable', 'boolean'],
            'alert_days' => ['nullable', 'array', 'max:6'],
            'alert_days.*' => ['integer', 'min:1', 'max:365', 'distinct'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }
}
