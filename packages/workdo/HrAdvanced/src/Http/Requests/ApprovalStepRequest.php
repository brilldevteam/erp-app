<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrApprovalStep;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\Approval\ConditionEvaluator;

/** Add or edit one chain step. Role and user ids must belong to the signed-in user's company. */
class ApprovalStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $cid = creatorId();
        $companyUser = Rule::exists('users', 'id')->where(fn ($q) => $q->where(fn ($w) => $w->where('id', $cid)->orWhere('created_by', $cid)));

        return [
            'name_en' => ['required', 'string', 'max:150'],
            'name_ar' => ['nullable', 'string', 'max:150'],
            'kind' => ['required', Rule::in(HrApprovalStep::KINDS)],
            'form_section' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'approver_type' => ['required', Rule::in(HrApprovalStep::APPROVER_TYPES)],
            'role_id' => ['nullable', 'integer', Rule::exists('roles', 'id')->where('created_by', $cid)],
            'user_id' => ['nullable', 'integer', $companyUser],
            'escalation_user_id' => ['nullable', 'integer', $companyUser],
            'position' => ['nullable', 'integer', 'min:1', 'max:100'],
            'condition' => ['nullable', 'array'],
            'condition.field' => ['required_with:condition', 'string', 'max:40', 'regex:/^[a-z0-9_]+$/'],
            'condition.operator' => ['required_with:condition', Rule::in(ConditionEvaluator::OPERATORS)],
            'condition.setting' => ['nullable', 'string', Rule::in([HrSetting::GM_LEAVE_DAYS, HrSetting::GM_LOAN_AMOUNT])],
            'condition.value' => ['nullable', 'numeric'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $condition = $this->input('condition');
            if (is_array($condition) && ($condition['setting'] ?? null) === null && ($condition['value'] ?? null) === null) {
                $v->errors()->add('condition.value', __('Choose a company setting or enter a value.'));
            }
            // A form section is signed and locked by one step only.
            $section = $this->input('form_section');
            $chain = $this->route('chain');
            $step = $this->route('step');
            if ($section !== null && $section !== '' && $chain !== null) {
                $taken = HrApprovalStep::where('created_by', creatorId())->where('chain_id', is_object($chain) ? $chain->id : (int) $chain)
                    ->where('form_section', $section)
                    ->when($step !== null, fn ($q) => $q->where('id', '!=', is_object($step) ? $step->id : (int) $step))->exists();
                if ($taken) {
                    $v->errors()->add('form_section', __('Another step of this chain already signs this form section.'));
                }
            }
        });
    }
}
