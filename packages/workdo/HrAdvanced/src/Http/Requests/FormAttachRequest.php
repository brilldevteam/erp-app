<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Services\Forms\FormRequestService;

class FormAttachRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'section' => ['required', Rule::in(FormRequestService::ATTACHMENT_SECTIONS)],
            'file' => ['required', 'file', 'max:' . FormRequestService::ATTACHMENT_MAX_KB],
        ];
    }
}
