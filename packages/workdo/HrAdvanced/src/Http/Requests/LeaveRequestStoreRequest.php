<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;

/** New leave request. Every id must belong to the company; the policy rules are checked by LeaveRequestService. */
class LeaveRequestStoreRequest extends FormRequest
{
    public const MAX_KB = 5120;

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $cid = creatorId();

        return [
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')->where('created_by', $cid)],
            'kind' => ['required', Rule::in(HrLeavePolicy::KINDS)],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'is_half_day' => ['nullable', 'boolean'],
            'half_day_type' => ['nullable', Rule::in(['before', 'after'])],
            'reason' => ['nullable', 'string', 'max:2000'],
            'handover_to_employee_id' => ['nullable', 'integer', Rule::exists('employees', 'id')->where('created_by', $cid)],
            'handover_items' => ['nullable', 'array', 'max:20'],
            'handover_items.*.label' => ['required', 'string', 'max:150'],
            'handover_items.*.department' => ['nullable', 'string', 'max:150'],
            'last_working_day' => ['nullable', 'date'],
            'destination_country' => ['nullable', 'string', 'max:100'],
            'destination_airport_id' => ['nullable', 'integer'],
            'address_abroad' => ['nullable', 'string', 'max:1000'],
            'phone_abroad' => ['nullable', 'string', 'max:50'],
            'address_local' => ['nullable', 'string', 'max:1000'],
            'phone_local' => ['nullable', 'string', 'max:50'],
            'ticket_option' => ['nullable', Rule::in(HrLeaveDetail::TICKET_OPTIONS)],
            'ticket_allowance_amount' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'conditions_accepted' => ['nullable', 'boolean'],
            'undertime_hours' => ['nullable', 'numeric', 'gt:0', 'max:24'],
            'with_permission' => ['nullable', 'boolean'],
            'medical_certificate' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'mimetypes:application/pdf,image/jpeg,image/png', 'max:' . self::MAX_KB],
        ];
    }
}
