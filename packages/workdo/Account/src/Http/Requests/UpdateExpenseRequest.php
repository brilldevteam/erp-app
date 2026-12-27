<?php

namespace Workdo\Account\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'expense_date' => 'required|date',
            'category_id' => 'required|exists:expense_categories,id',
            'cost_centre_id' => 'nullable|integer',
            'project_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('finance_projects', 'id')->where('created_by', creatorId())],
            'bank_account_id' => 'required|exists:bank_accounts,id',
            'chart_of_account_id' => 'required|exists:chart_of_accounts,id',
            'amount' => 'required|numeric|min:0',
            'currency_code' => 'required|string|size:3',
            'exchange_rate' => 'required|numeric|gt:0',
            'description' => 'nullable|string',
            'reference_number' => 'nullable|string|max:255',
        ];
    }
}
