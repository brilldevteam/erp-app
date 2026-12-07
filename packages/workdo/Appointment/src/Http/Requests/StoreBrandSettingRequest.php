<?php

namespace Workdo\Appointment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreBrandSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'settings.logo_dark'  => 'nullable|string',
            'settings.favicon'    => 'nullable|string',
            'settings.titleText'  => 'required|string|max:255',
            'settings.footerText' => 'required|string|max:500',
        ];
    }

    public function messages(): array
    {
        return [
            'settings.titleText.required'  => __('The title text field is required.'),
            'settings.titleText.max'       => __('The title text may not be greater than 255 characters.'),
            'settings.footerText.required' => __('The footer text field is required.'),
            'settings.footerText.max'      => __('The footer text may not be greater than 500 characters.'),
        ];
    }
}
