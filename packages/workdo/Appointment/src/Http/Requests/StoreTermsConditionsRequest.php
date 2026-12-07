<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreTermsConditionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settings.content' => 'required|string',
            'settings.enabled' => 'required|boolean',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.content.required' => __('The terms & conditions content field is required.'),
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $content = $this->input('settings.content', '');
            if (trim(strip_tags($content)) === '') {
                $validator->errors()->add('settings.content', __('The terms & conditions content field is required.'));
            }
        });
    }
}
