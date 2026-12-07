<?php

namespace Workdo\ContractTemplate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContractTemplateActionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [
            'subject' => 'required|string|max:255',
            'type_id' => ['required', Rule::exists('contract_types', 'id')->where('created_by', creatorId())],
            'comments_duplicate' => 'nullable|boolean',
            'notes_duplicate' => 'nullable|boolean',
            'attachments_duplicate' => 'nullable|boolean',
        ];

        // Check if this is a convert action by checking the route
        $isConvert = $this->route()->getName() === 'contract-templates.convert-to-contract';

        if ($isConvert) {
            $rules['value'] = 'required|numeric|min:0|max:99999999.99';
            $rules['start_date'] = 'required|date';
            $rules['end_date'] = 'required|date|after_or_equal:start_date';
            $rules['user_id'] = ['required', Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->where('created_by', creatorId())->orWhere('id', creatorId())))];
            $rules['status'] = 'required|in:pending,accepted,declined,closed';
        } else {
            $rules['value'] = 'nullable|numeric|min:0|max:99999999.99';
            $rules['start_date'] = 'nullable|date';
            $rules['end_date'] = 'nullable|date|after_or_equal:start_date';
            $rules['status'] = 'required|in:draft,active,archived';
        }

        return $rules;
    }
}
