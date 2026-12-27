<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ApprovalDelegationRequest extends FormRequest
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
            'user_id' => ['nullable', 'integer', $companyUser],
            'delegate_user_id' => ['required', 'integer', $companyUser],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'after_or_equal:today'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The delegator is the signed-in user; only a manager (manage-hra-delegations) may name someone else. Nobody delegates to
     * themself, a manager cannot hand another person's approvals to themself, and a delegation lasts at most 90 days.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $me = (int) $this->user()->id;
            $delegator = $this->delegatorId();
            $delegate = (int) $this->input('delegate_user_id');
            if ($delegator === $delegate) {
                $v->errors()->add('delegate_user_id', __('Choose someone other than the person who delegates.'));
            } elseif ($delegate === $me) {
                $v->errors()->add('delegate_user_id', __('You cannot take over another person\'s approvals.'));
            }
            $start = \DateTime::createFromFormat('Y-m-d', (string) $this->input('starts_on'));
            $end = \DateTime::createFromFormat('Y-m-d', (string) $this->input('ends_on'));
            if ($start && $end && $start->diff($end)->days > 89) {
                $v->errors()->add('ends_on', __('A delegation can last at most 90 days.'));
            }
        });
    }

    /** Only a manager may name another delegator; everybody else always delegates their own approvals. */
    public function delegatorId(): int
    {
        $manage = $this->user()->can('manage-hra-delegations');

        return $manage && $this->input('user_id') ? (int) $this->input('user_id') : (int) $this->user()->id;
    }
}
