<?php

namespace Workdo\ContractTemplate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContractTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject' => 'required|max:255',
            'value' => 'nullable|numeric|min:0|max:99999999.99',
            'type_id' => ['required', Rule::exists('contract_types', 'id')->where('created_by', creatorId())],
            'status' => 'required|in:draft,active,archived',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'description' => 'nullable|string',
        ];
    }
}
