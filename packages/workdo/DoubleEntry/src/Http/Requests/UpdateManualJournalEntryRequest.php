<?php

namespace Workdo\DoubleEntry\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateManualJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'journal_date' => 'required|date',
            'description' => 'required|string|min:5',
            'reference_type' => 'nullable|string|max:50',
            'reference_id' => 'nullable|integer',
            'items' => 'required|array|min:2',
            'items.*.account_id' => 'required|integer|exists:chart_of_accounts,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.debit_amount' => 'nullable|numeric|min:0',
            'items.*.credit_amount' => 'nullable|numeric|min:0'
        ];
    }

    public function messages(): array
    {
        return [
            'journal_date.required' => __('Journal date is required'),
            'description.required' => __('Description is required'),
            'description.min' => __('Description must be at least 5 characters'),
            'items.required' => __('At least 2 line items required'),
            'items.min' => __('At least 2 line items required'),
            'items.*.account_id.required' => __('Account is required for each item'),
            'items.*.account_id.exists' => __('Selected account does not exist')
        ];
    }
}
