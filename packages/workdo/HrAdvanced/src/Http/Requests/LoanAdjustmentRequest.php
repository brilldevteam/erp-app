<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Body of the loan adjustment endpoints (skip, reschedule, early settle, write off, cancel, move to settlement). A reason is always required. */
class LoanAdjustmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $action = $this->route()?->getActionMethod();

        return [
            'reason' => ['required', 'string', 'max:2000'],
            'due_month' => [Rule::requiredIf($action === 'reschedule'), 'nullable', 'string', 'regex:/^\d{4}-\d{2}(-\d{2})?$/'],
            'via' => [Rule::requiredIf($action === 'earlySettle'), 'nullable', 'in:payroll,cash'],
            'reference' => ['nullable', 'string', 'max:120', Rule::requiredIf($action === 'earlySettle' && $this->input('via') === 'cash')],
        ];
    }
}
