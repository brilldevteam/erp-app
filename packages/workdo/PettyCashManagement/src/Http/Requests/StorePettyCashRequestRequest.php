<?php

namespace Workdo\PettyCashManagement\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePettyCashRequestRequest extends FormRequest
{
    use ChecksPettyCashInput;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id'          => $this->personRule('petty-cash-requests'),
            'categorie_id'     => $this->categoryRule(),
            'requested_amount' => $this->amountRule(),
            'request_date'     => 'required|date',
            'remarks'          => 'nullable|string|max:5000',
        ] + \Workdo\PettyCashManagement\Services\PettyCashAttachmentService::rules();
    }

    public function messages(): array
    {
        return \Workdo\PettyCashManagement\Services\PettyCashAttachmentService::messages();
    }
}
