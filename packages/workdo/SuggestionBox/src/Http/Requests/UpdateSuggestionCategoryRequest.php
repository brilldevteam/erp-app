<?php

namespace Workdo\SuggestionBox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSuggestionCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'          => 'required|string|max:100',
            'color'         => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'display_order' => 'required|integer|min:0|max:999999',
            'description'   => 'nullable|string|max:500',
            'is_active'     => 'boolean',
        ];
    }
}