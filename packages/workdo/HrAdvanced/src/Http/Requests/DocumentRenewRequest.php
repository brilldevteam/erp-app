<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Renewal of a current document: new version. Number defaults to the old one. */
class DocumentRenewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'number' => ['nullable', 'string', 'max:100'],
            'issue_date' => ['nullable', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:issue_date'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:' . DocumentStoreRequest::MAX_KB],
            'meta' => ['nullable', 'array'],
            'meta.*' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
