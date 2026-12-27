<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrDocumentType;

/** New document (version 1). `employee_id` and `document_type_id` must belong to the company. */
class DocumentStoreRequest extends FormRequest
{
    public const MAX_KB = 5120;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('created_by', creatorId())],
            'document_type_id' => ['required', 'integer', Rule::exists('hra_document_types', 'id')->where('created_by', creatorId())->where('is_active', true)],
            'number' => ['nullable', 'string', 'max:100'],
            'issue_date' => ['nullable', 'date'],
            'expiry_date' => ['nullable', 'date', 'after_or_equal:issue_date'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:' . self::MAX_KB],
            'meta' => ['nullable', 'array'],
            'meta.*' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $type = HrDocumentType::forCompany(creatorId())->find((int) $this->input('document_type_id'));
            if ($type && $type->requires_number && trim((string) $this->input('number')) === '') {
                $v->errors()->add('number', __('The number is required for this document type.'));
            }
        });
    }
}
