<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The user's stored signature: a drawn PNG data URL or an uploaded PNG/JPG, 300 KB at most (verified by SignatureService). */
class FormSignatureRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'signature_data' => ['nullable', 'string', 'max:500000', 'required_without:image'],
            'image' => ['nullable', 'file', 'max:300', 'mimes:png,jpg,jpeg', 'required_without:signature_data'],
        ];
    }
}
