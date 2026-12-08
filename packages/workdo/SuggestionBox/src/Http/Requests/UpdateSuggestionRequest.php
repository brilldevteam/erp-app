<?php

namespace Workdo\SuggestionBox\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSuggestionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'title'        => 'required|string|max:255',
            'category_id'  => ['required', Rule::exists('suggestion_categories', 'id')->where('created_by', creatorId())],
            'description'  => 'required|string|max:500',
            'is_anonymous' => 'nullable|boolean',
        ];
    }

    public function messages(){
        return [
            'category_id.required' => __('The category field is required.'),
        ];
    }
}