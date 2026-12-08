<?php

namespace Workdo\PettyCashManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePettyCashRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'date'         => 'required|date',
            'added_amount' => 'required|numeric|min:0|max:99999999.99',
            'remarks'      => 'nullable|string|max:1000',
            // An approved fund cannot be edited at all (the controller says so), so only drafts need the bank check.
            'bank_account_id' => (int) $this->route('pettycash')?->status === 1
                ? ['nullable']
                : \Workdo\PettyCashManagement\Services\PettyCashLedger::bankAccountRule(),
        ];
    }

    public function messages(): array
    {
        return [
            'date.required' => __('Date is required.'),
            'date.date' => __('Please enter a valid date.'),
            'added_amount.required' => __('Added amount is required.'),
            'added_amount.numeric' => __('Added amount must be a number.'),
            'added_amount.min' => __('Added amount cannot be negative.'),
        ] + \Workdo\PettyCashManagement\Services\PettyCashLedger::bankAccountMessages();
    }
}
