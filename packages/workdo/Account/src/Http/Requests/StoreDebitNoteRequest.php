<?php

namespace Workdo\Account\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDebitNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'vendor_id' => 'required|exists:users,id',
            'cost_centre_id' => 'nullable|integer',
            'debit_note_date' => 'required|date',
            'currency_code' => 'required|string|size:3',
            'exchange_rate' => 'required|numeric|gt:0',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:product_service_items,id',
            'items.*.account_id' => 'required|integer',
            'items.*.project_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('finance_projects', 'id')->where('created_by', creatorId())],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.unit_price' => 'required|numeric|min:0',
        ];
    }
}
