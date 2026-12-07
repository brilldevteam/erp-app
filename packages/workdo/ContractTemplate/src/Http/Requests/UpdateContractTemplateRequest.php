<?php

namespace Workdo\ContractTemplate\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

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
            'value' => 'nullable|numeric',
            'type_id' => 'required|exists:contract_types,id',
            'status' => 'required|in:draft,active,archived',
            'start_date' => 'nullable|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
            'description' => 'nullable|string',
        ];
    }
}
