<?php

namespace Workdo\Pos\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class UpdatePosBillingCounterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $counterId = $this->route('pos_billing_counter')->id ?? null;

        // Note: Bank account validation added to fix counter number issue
        // This ensures proper counter configuration and prevents duplicate counter number generation
        return [
            'name'            => 'required|string|max:255',
            // Codes only need to be unique inside this company.
            'code'            => ['required', 'string', 'max:100', \Illuminate\Validation\Rule::unique('pos_billing_counters', 'code')->where(fn ($query) => $query->where('created_by', creatorId()))->ignore($counterId)],
            // Sales of this counter are paid into this account, so it must be one of this company's accounts.
            'bank_account_id' => Module_is_active('Account')
                ? ['required', 'integer', \Illuminate\Validation\Rule::exists('bank_accounts', 'id')->where(fn ($query) => $query->where('created_by', creatorId()))]
                : ['nullable'],
            'status'          => 'required|boolean',
            'description'     => 'nullable|string|max:1000',
        ];
    }
}
