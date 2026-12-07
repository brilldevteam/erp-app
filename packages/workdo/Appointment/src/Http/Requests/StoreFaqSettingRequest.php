<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreFaqSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settings.faq_title'                   => 'required|string|max:255',
            'settings.faq_description'             => 'required|string|max:500',
            'settings.faq_questions'               => 'required|array|min:1',
            'settings.faq_questions.*.title'       => 'required|string|max:255',
            'settings.faq_questions.*.description' => 'required|string',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.faq_title.required'                   => __('The FAQ title field is required.'),
            'settings.faq_title.max'                        => __('The FAQ title may not be greater than 255 characters.'),
            'settings.faq_description.required'             => __('The FAQ description field is required.'),
            'settings.faq_description.max'                  => __('The FAQ description may not be greater than 500 characters.'),
            'settings.faq_questions.required'               => __('At least one FAQ question is required.'),
            'settings.faq_questions.min'                    => __('At least one FAQ question is required.'),
            'settings.faq_questions.*.title.required'       => __('The question title field is required.'),
            'settings.faq_questions.*.description.required' => __('The question description field is required.'),
        ];
    }
}
