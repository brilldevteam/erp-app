<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApprovalSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $cid = creatorId();

        return [
            'approval_gm_leave_days' => ['required', 'numeric', 'min:0', 'max:3650'],
            'approval_gm_loan_amount' => ['required', 'numeric', 'min:0', 'max:1000000000'],
            'approval_escalation_working_days' => ['required', 'integer', 'min:1', 'max:30'],
            'approval_escalation_user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($w) => $w->where('id', $cid)->orWhere('created_by', $cid)))],
        ];
    }
}
