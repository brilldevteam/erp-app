<?php

namespace Workdo\BudgetPlanner\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetAllocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'budget_id' => ['required', Rule::exists('budgets', 'id')->where('created_by', creatorId())],
            'account_id' => ['required', Rule::exists('chart_of_accounts', 'id')->where('created_by', creatorId())],
            'allocated_amount' => 'required|numeric|min:0|max:9999999999.99',
        ];
    }
}