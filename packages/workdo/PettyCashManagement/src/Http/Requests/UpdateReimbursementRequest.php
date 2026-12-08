<?php

namespace Workdo\PettyCashManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateReimbursementRequest extends FormRequest
{
    use ChecksPettyCashInput;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id'       => $this->personRule('reimbursements', (int) $this->route('reimbursement')?->user_id),
            'category_id'   => $this->categoryRule(),
            'amount'        => $this->amountRule(),
            'request_date'     => 'required|date',
            'receipt_path'  => 'nullable|file|mimes:jpeg,jpg,png,pdf|max:2048',
            'description'   => 'nullable|string|max:5000',
        ];
    }
}
