<?php

namespace Workdo\Contract\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'subject' => 'required|max:255',
            'scope_of_work' => 'required|string',
            'user_id' => ['required', Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->where('created_by', creatorId())->orWhere('id', creatorId())))],
            'value' => 'required|numeric|min:0|max:99999999.99',
            'amount_paid' => 'nullable|numeric|min:0|max:99999999.99',
            'type_id' => ['required', Rule::exists('contract_types', 'id')->where('created_by', creatorId())],
            'start_date' => 'required|date',
            'end_date' => 'required|date|after:start_date',
            'description' => 'nullable',
            'status' => 'required|in:pending,accepted,declined,closed,draft,active,archived'
        ];
    }

    public function messages(): array
    {
        return [
            'user_id.required' => __('The user field is required.'),
            'user_id.exists'   => __('The selected user is invalid.'),
            'type_id.required' => __('The type field is required.'),
            'type_id.exists'   => __('The selected type is invalid.'),
        ];
    }
}
