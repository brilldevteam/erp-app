<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Workdo\HrAdvanced\Models\HrSettlementLine;

/** Add (POST) or edit (PUT) a manual settlement line. The kind decides payment or deduction; amount is always positive. */
class SettlementLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'kind' => [$this->isMethod('POST') ? 'required' : 'nullable', 'in:' . implode(',', HrSettlementLine::MANUAL_KINDS)],
            'label' => ['required', 'string', 'max:190'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999.99'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
