<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Form designer: the editable parts of a draft revision (see FormTemplateService::saveDraft). */
class FormTemplateSaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'format_no' => ['nullable', 'string', 'max:40'],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
            'revision_date' => ['nullable', 'date_format:Y-m-d'],
            'format_confirmed' => ['nullable', 'boolean'],
            'conditions_en' => ['nullable', 'string', 'max:8000'],
            'conditions_ar' => ['nullable', 'string', 'max:8000'],
            'distribution' => ['nullable', 'array'],
            'distribution.to' => ['nullable', 'array', 'max:20'],
            'distribution.to.*.en' => ['nullable', 'string', 'max:100'],
            'distribution.to.*.ar' => ['nullable', 'string', 'max:100'],
            'distribution.cc' => ['nullable', 'array', 'max:20'],
            'distribution.cc.*.en' => ['nullable', 'string', 'max:100'],
            'distribution.cc.*.ar' => ['nullable', 'string', 'max:100'],
            'sections' => ['nullable', 'array', 'max:30'],
            'sections.*.key' => ['required', 'string', 'max:40'],
            'sections.*.title_en' => ['nullable', 'string', 'max:250'],
            'sections.*.title_ar' => ['nullable', 'string', 'max:250'],
            'sections.*.fields' => ['nullable', 'array', 'max:60'],
            'sections.*.fields.*.key' => ['required', 'string', 'max:40'],
            'sections.*.fields.*.label_en' => ['nullable', 'string', 'max:250'],
            'sections.*.fields.*.label_ar' => ['nullable', 'string', 'max:250'],
            'sections.*.items' => ['nullable', 'array', 'max:60'],
            'sections.*.items.*.key' => ['nullable', 'string', 'max:60'],
            'sections.*.items.*.label_en' => ['required', 'string', 'max:250'],
            'sections.*.items.*.label_ar' => ['nullable', 'string', 'max:250'],
        ];
    }
}
