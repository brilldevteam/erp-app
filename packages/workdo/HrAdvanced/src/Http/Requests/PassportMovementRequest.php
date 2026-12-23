<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrPassportMovement;

class PassportMovementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('created_by', creatorId())],
            'action' => ['required', Rule::in(['out', 'in'])],
            'holder' => ['required', Rule::in(HrPassportMovement::HOLDERS)],
            'moved_at' => ['nullable', 'date'],
            'document_id' => ['nullable', 'integer', Rule::exists('hra_documents', 'id')->where('created_by', creatorId())->where('employee_id', (int) $this->input('employee_id'))],
            'reason' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** "in" = back in the company safe; "out" = anywhere else. */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            if ($this->input('action') === 'in' && $this->input('holder') !== 'hr_safe') {
                $v->errors()->add('holder', __('A passport that comes in is held by the HR safe.'));
            }
            if ($this->input('action') === 'out' && $this->input('holder') === 'hr_safe') {
                $v->errors()->add('holder', __('A passport that goes out is held by someone other than the HR safe.'));
            }
        });
    }
}
