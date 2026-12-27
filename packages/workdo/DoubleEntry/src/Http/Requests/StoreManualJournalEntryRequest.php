<?php

namespace Workdo\DoubleEntry\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Workdo\Account\Models\JournalEntryItem;

class StoreManualJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'journal_date' => 'required|date',
            'reverses_on' => 'nullable|date',
            'description' => 'required|string|min:5|max:2000',
            'reference_type' => 'nullable|string|max:50',
            'items' => 'required|array|min:2|max:200',
            'items.*.id' => 'nullable|integer',
            'items.*.account_id' => ['required', 'integer', Rule::exists('chart_of_accounts', 'id')->where('created_by', creatorId())->where('is_active', 1)],
            'items.*.cost_centre_id' => 'nullable|integer',
            'items.*.project_id' => ['nullable', 'integer', Rule::exists('finance_projects', 'id')->where('created_by', creatorId())],
            'items.*.counterparty_company_id' => ['nullable', 'integer'],   // E2a: checked against the account flag and group grants on save
            'items.*.contact_id' => ['nullable', 'integer', Rule::in(JournalEntryItem::contactOptions(creatorId())->pluck('id')->all())],
            'items.*.description' => 'nullable|string|max:255',
            'items.*.debit_amount' => 'nullable|numeric|min:0|max:9999999999',
            'items.*.credit_amount' => 'nullable|numeric|min:0|max:9999999999',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $debit = $credit = 0;
            foreach ($this->input('items') as $item) {
                $lineDebit = round((float) ($item['debit_amount'] ?? 0), 2);
                $lineCredit = round((float) ($item['credit_amount'] ?? 0), 2);

                if (($lineDebit > 0) === ($lineCredit > 0)) {
                    $validator->errors()->add('items', __('Each line item must have either a debit or a credit amount, not both or neither.'));

                    return;
                }

                $debit += $lineDebit;
                $credit += $lineCredit;
            }

            if (round($debit, 2) !== round($credit, 2)) {
                $validator->errors()->add('items', __('Journal entry is not balanced. Debit and credit must be equal.'));
            }
        });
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
