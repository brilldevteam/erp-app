<?php

namespace Workdo\HrAdvanced\Services\Leave;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrLeaveReturnItem;

/**
 * Re-joining after leave: actual return date, delay days, hand-back checklist, delay treatment, status back to working.
 *
 * delay_days = actual return date - approved end date - 1, never below zero. When the policy has counts_holidays_in_delay = false,
 * Hrm holidays inside the delay window (end + 1 ... return - 1) are subtracted. Delay treatment (HR choice, required when delay > 0):
 * unpaid -> payroll item delay_days; annual_balance -> ledger "taken" row in the annual bucket; none -> only recorded.
 */
class RejoinService
{
    /** Kinds that need the hand-back checklist. Sick and local leave simply end with "back to work". */
    public const CHECKLIST_KINDS = ['annual', 'business', 'emergency', 'unpaid', 'maternity', 'hajj', 'omrah'];

    public function __construct(
        private LeaveBalanceService $balances,
        private PayrollItemService $payrollItems,
        private OnLeaveSync $sync,
        private LeaveDays $days,
    ) {
    }

    /** The checklist rows of a leave, created (all outstanding) on first use. */
    public function checklist(int $companyId, HrLeaveDetail $detail): Collection
    {
        if (!in_array($detail->kind, self::CHECKLIST_KINDS, true)) {
            return collect();
        }
        foreach (HrLeaveReturnItem::ITEMS as $item) {
            if (!HrLeaveReturnItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('item', $item)->exists()) {
                HrLeaveReturnItem::createForCompany($companyId, ['leave_application_id' => $detail->leave_application_id, 'item' => $item, 'status' => 'outstanding']);
            }
        }

        return HrLeaveReturnItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->orderBy('id')->get();
    }

    public function updateItem(int $companyId, User $actor, HrLeaveDetail $detail, string $item, string $status, ?string $notes): HrLeaveReturnItem
    {
        if (!in_array($status, HrLeaveReturnItem::STATUSES, true) || !in_array($item, HrLeaveReturnItem::ITEMS, true)) {
            throw ValidationException::withMessages(['item' => __('The checklist item is not valid.')]);
        }
        if (!in_array($detail->state, ['approved', 'ended'], true)) {
            throw ValidationException::withMessages(['state' => __('The checklist is only used for approved leave.')]);
        }
        $this->checklist($companyId, $detail);
        $row = HrLeaveReturnItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('item', $item)->firstOrFail();
        $row->update([
            'status' => $status, 'notes' => $notes !== null ? mb_substr(trim($notes), 0, 1000) : $row->notes,
            'confirmed_by' => $status === 'outstanding' ? null : $actor->id, 'confirmed_at' => $status === 'outstanding' ? null : now(),
        ]);

        return $row;
    }

    /** Delay days for a leave that ended on $approvedEnd and was resumed on $actualReturn. */
    public function delayDays(int $companyId, HrLeaveDetail $detail, Carbon|string $approvedEnd, Carbon|string $actualReturn): int
    {
        $end = Carbon::parse($approvedEnd)->startOfDay();
        $back = Carbon::parse($actualReturn)->startOfDay();
        $delay = max(0, (int) $end->diffInDays($back, false) - 1);
        if ($delay > 0) {
            $policy = $detail->policy_id ? HrLeavePolicy::forCompany($companyId)->find($detail->policy_id) : null;
            if ($policy && !$policy->counts_holidays_in_delay) {
                $delay = max(0, $delay - $this->days->holidaysBetween($companyId, $end, $back));
            }
        }

        return $delay;
    }

    /**
     * @param array $input actual_return_date (Y-m-d), delay_treatment?, notes?, confirm_outstanding? (bool), override_reason?
     * @param bool $canConfirmOutstanding caller may close the checklist with open items (HR) - needs override_reason
     */
    public function record(int $companyId, User $actor, int $applicationId, array $input, bool $canConfirmOutstanding = false): HrLeaveDetail
    {
        return DB::transaction(function () use ($companyId, $actor, $applicationId, $input, $canConfirmOutstanding) {
            $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $applicationId)->lockForUpdate()->firstOrFail();
            $application = $detail->application()->lockForUpdate()->firstOrFail();
            if ($detail->state !== 'approved' || $detail->returned_at !== null) {
                throw ValidationException::withMessages(['state' => __('Only an approved leave that has not been closed can be re-joined.')]);
            }
            if (in_array($detail->kind, LeaveRequestService::NO_REJOIN, true)) {
                throw ValidationException::withMessages(['kind' => __('This leave type has no re-joining step.')]);
            }
            try {
                $back = Carbon::parse((string) ($input['actual_return_date'] ?? ''))->startOfDay();
            } catch (\Throwable) {
                throw ValidationException::withMessages(['actual_return_date' => __('Enter the actual return date.')]);
            }
            $start = Carbon::parse($application->start_date->format('Y-m-d'))->startOfDay();
            $end = Carbon::parse($application->end_date->format('Y-m-d'))->startOfDay();
            if ($back->lt($start)) {
                throw ValidationException::withMessages(['actual_return_date' => __('The return date cannot be before the leave started.')]);
            }
            if ($back->gt(now()->startOfDay())) {
                throw ValidationException::withMessages(['actual_return_date' => __('The return date cannot be in the future.')]);
            }

            // Checklist: nothing outstanding unless HR confirms with a reason.
            $overrideReason = null;
            $items = $this->checklist($companyId, $detail);
            if ($items->contains('status', 'outstanding')) {
                $reason = trim((string) ($input['override_reason'] ?? ''));
                if (empty($input['confirm_outstanding']) || !$canConfirmOutstanding) {
                    throw ValidationException::withMessages(['checklist' => __('Some items are still outstanding. Confirm them, or have HR close the leave with a reason.')]);
                }
                if ($reason === '') {
                    throw ValidationException::withMessages(['override_reason' => __('A reason is required to close the leave with outstanding items.')]);
                }
                $overrideReason = $reason;
            }

            $delay = $this->delayDays($companyId, $detail, $end, $back);
            $treatment = (string) ($input['delay_treatment'] ?? '');
            if ($delay > 0 && !in_array($treatment, HrLeaveDetail::DELAY_TREATMENTS, true)) {
                throw ValidationException::withMessages(['delay_treatment' => __('Choose how the :n delay day(s) are treated.', ['n' => $delay])]);
            }
            if ($delay === 0) {
                $treatment = 'none';
            }

            $detail->forceFill([
                'actual_return_date' => $back->toDateString(), 'delay_days' => $delay, 'delay_treatment' => $treatment,
                'returned_recorded_by' => $actor->id, 'returned_at' => now(), 'state' => 'ended',
                'rejoin_notes' => isset($input['notes']) ? mb_substr(trim((string) $input['notes']), 0, 2000) : null,
                'rejoin_override_reason' => $overrideReason,
            ])->save();

            if ($delay > 0 && $treatment === 'unpaid') {
                $this->payrollItems->upsert($detail, 'delay_days', (float) $delay, $end->copy()->addDay()->toDateString(), $actor->id, 'Delay days after leave');
            } elseif ($delay > 0 && $treatment === 'annual_balance') {
                $this->balances->post($companyId, [
                    'employee_id' => $detail->employee_id, 'bucket' => 'annual', 'year' => $back->year, 'entry_type' => 'taken', 'source' => 'delay',
                    'days' => -$delay, 'effective_date' => $back->toDateString(), 'leave_application_id' => $application->id,
                    'reason' => 'Delay days after leave',
                ], $actor->id);
            }

            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $detail->employee_id)->first();
            if ($profile) {
                $profile->update(['last_rejoin_date' => $back->toDateString()]);
            }
            $this->sync->syncEmployee($companyId, $detail->employee_id);

            return $detail->fresh();
        });
    }
}
