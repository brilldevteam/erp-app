<?php

namespace Workdo\BudgetPlanner\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBudgetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'budget_name' => 'required|string|max:255',
            'period_id' => ['required', Rule::exists('budget_periods', 'id')->where('created_by', creatorId())],
            'budget_type' => 'required|in:operational,capital,cash_flow',

        ];
    }
}