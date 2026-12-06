<?php

namespace Workdo\Taskly\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProjectPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $projectPayment = $this->route('projectPayment');

        return [
            'payment_date' => 'required|date',
            'due_date' => 'required|date|after_or_equal:payment_date',
            // Project, customer, bank account and milestones must all belong to this company / project.
            'project_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('projects', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'customer_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('users', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'bank_account_id' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('bank_accounts', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))],
            'payment_terms' => 'nullable|string',
            'notes' => 'nullable|string',
            'items' => 'required|array|min:1',
            'items.*.milestone_id' => ['required', 'integer', \Illuminate\Validation\Rule::exists('project_milestones', 'id')->where(fn ($query) => $query->where('project_id', (int) $this->input('project_id')))],
            'items.*.price' => 'required|numeric|min:0',
            'items.*.discount_percentage' => 'nullable|numeric|min:0|max:100',
            'items.*.discount_amount' => 'nullable|numeric|min:0',
            'status' => [
                'sometimes',
                Rule::in(['draft']),
                function ($attribute, $value, $fail) use ($projectPayment) {
                    if ($projectPayment && $projectPayment->status !== 'draft') {
                        $fail(__('Only draft payments can be updated.'));
                    }
                },
            ],
        ];
    }
}
