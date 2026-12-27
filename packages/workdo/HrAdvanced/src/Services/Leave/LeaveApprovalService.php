<?php

namespace Workdo\HrAdvanced\Services\Leave;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;

/**
 * Approve, reject and cancel leave; edit the HR section (paid / unpaid / eligible days).
 *
 * Approval is BLOCKED when the employee's current QID or passport expires on or before the leave end date, unless the caller
 * holds override-hra-leave-expiry and gives a reason (stored on the leave, audited). On approval, in one transaction with row locks:
 * Hrm status approved, ledger "taken" rows (once), payroll items, profile last_vacation_date, profile status sync. Nothing else fires.
 */
class LeaveApprovalService
{
    /** Kinds that do not move last_vacation_date (short or partial absences). */
    private const NOT_A_VACATION = ['local', 'sick', 'undertime'];

    public function __construct(
        private LeaveBalanceService $balances,
        private PayrollItemService $payrollItems,
        private OnLeaveSync $sync,
        private LeavePolicyResolver $policies,
    ) {
    }

    /**
     * Refuses an approval that would take a leave balance below zero, re-checked at approval because the balance can change
     * after the request (other approvals, adjustments). Only kinds whose policy sets yearly days are checked: while the policy
     * is a placeholder (no days set) the request already carries the "policy not set" warning and approval stays allowed.
     * The days and buckets match postTaken(): own kind, and the days above the per-request limit from annual.
     */
    private function assertBalance(int $companyId, HrLeaveDetail $detail, LeaveApplication $application): void
    {
        $days = (float) $detail->days;
        if ($detail->kind === 'undertime' || $days <= 0) {
            return;
        }
        $excess = min((float) $detail->excess_annual_days, $days);
        $need = [$detail->kind => round($days - $excess, 2)];
        if ($excess > 0) {
            $need['annual'] = round(($need['annual'] ?? 0) + $excess, 2);
        }
        $year = (int) Carbon::parse($application->start_date)->format('Y');
        $employeeId = (int) $detail->employee_id;
        foreach ($need as $bucket => $amount) {
            if ($amount <= 0) {
                continue;
            }
            $policy = $this->policies->forEmployee($companyId, $employeeId, $bucket);
            if (!$policy || $policy->entitlement_days_per_year === null) {
                continue;
            }
            $available = (float) $this->balances->available($companyId, $employeeId, $policy, $bucket, $year, $application->id);
            if ($amount > $available) {
                throw ValidationException::withMessages(['state' => __('Cannot approve: the :type balance is not enough. Available: :available days, needed: :needed days.', [
                    'type' => __(ucfirst($bucket) . ' leave'), 'available' => $available, 'needed' => $amount,
                ])]);
            }
        }
    }

    /** Locks the application + detail rows of this company. */
    private function lock(int $companyId, int $applicationId): array
    {
        $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $applicationId)->lockForUpdate()->first();
        $application = $detail ? LeaveApplication::where('created_by', $companyId)->where('id', $applicationId)->lockForUpdate()->first() : null;
        if (!$detail || !$application) {
            abort(404);
        }

        return [$detail, $application];
    }

    /**
     * Documents (QID, passport) that expire on or before the leave end date.
     * @return array<int, array{code:string, document_id:int, expiry_date:string}>
     */
    public function expiryConflicts(int $companyId, int $employeeId, Carbon|string $endDate): array
    {
        $end = Carbon::parse($endDate)->toDateString();
        $out = [];
        foreach (['qid', 'passport'] as $code) {
            $typeId = HrDocumentType::forCompany($companyId)->where('code', $code)->value('id');
            $doc = $typeId ? HrDocument::forCompany($companyId)->current()->where('employee_id', $employeeId)->where('document_type_id', $typeId)->whereNotNull('expiry_date')->first() : null;
            if ($doc && $doc->expiry_date->format('Y-m-d') <= $end) {
                $out[] = ['code' => $code, 'document_id' => $doc->id, 'expiry_date' => $doc->expiry_date->format('Y-m-d')];
            }
        }

        return $out;
    }

    /**
     * A leave that belongs to an HR form still in approval is decided only through that form's approval chain: the direct
     * approve / reject / cancel on the Leave page is refused. The form's own posting passes via_chain = true.
     */
    private function assertNotInFormApproval(int $companyId, int $applicationId, array $options): void
    {
        if (!empty($options['via_chain']) || !Schema::hasTable('hra_form_requests')) {
            return;
        }
        $inChain = DB::table('hra_form_requests')->where('created_by', $companyId)->where('leave_application_id', $applicationId)
            ->whereIn('status', ['submitted', 'in_approval'])->exists();
        if ($inChain) {
            throw ValidationException::withMessages(['state' => __('This leave is part of an HR form that is in approval. It is decided through the form\'s approval chain.')]);
        }
    }

    /**
     * @param array $hr optional HR section: hr_paid_days, hr_unpaid_days, hr_unpaid_hours, hr_eligible_paid_days
     * @param array $options comment?, override_reason?, can_override (bool), via_chain? (true when called by the form posting)
     */
    public function approve(int $companyId, User $actor, int $applicationId, array $hr = [], array $options = []): HrLeaveDetail
    {
        return DB::transaction(function () use ($companyId, $actor, $applicationId, $hr, $options) {
            [$detail, $application] = $this->lock($companyId, $applicationId);
            $this->assertNotInFormApproval($companyId, $applicationId, $options);
            if ($detail->state !== 'requested' || $application->status !== 'pending') {
                throw ValidationException::withMessages(['state' => __('Only a pending request can be approved.')]);
            }
            // Nobody approves their own leave, unless they hold the override permission.
            if ((int) $application->employee_id === (int) $actor->id && !($options['can_override'] ?? false)) {
                throw ValidationException::withMessages(['state' => __('You cannot approve your own leave.')]);
            }

            $override = null;
            if ($detail->kind !== 'undertime') {
                $conflicts = $this->expiryConflicts($companyId, $detail->employee_id, $application->end_date);
                if ($conflicts) {
                    $reason = trim((string) ($options['override_reason'] ?? ''));
                    if (empty($options['can_override'])) {
                        throw ValidationException::withMessages(['expiry' => __('Cannot approve: the QID or passport expires before the leave ends. An HR override with a reason is needed.')]);
                    }
                    if ($reason === '') {
                        throw ValidationException::withMessages(['override_reason' => __('A reason is required to approve leave over a document expiry.')]);
                    }
                    $override = $reason;
                }
            }

            $this->assertBalance($companyId, $detail, $application);

            $values = $this->hrValues($detail, $hr);
            $detail->fill($values);
            if ($override !== null) {
                $detail->forceFill(['hr_override_reason' => $override, 'hr_override_by' => $actor->id, 'hr_override_at' => now()]);
            }
            $detail->state = 'approved';
            $detail->save();

            $application->status = 'approved';
            $application->approved_by = $actor->id;
            $application->approved_at = now();
            $application->approver_comment = $options['comment'] ?? null;
            $application->save();

            $this->balances->postTaken($detail, $application, $actor->id);
            $this->payrollItems->syncLeaveItems($detail, $actor->id);

            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $detail->employee_id)->first();
            if ($profile && !in_array($detail->kind, self::NOT_A_VACATION, true)) {
                $profile->update(['last_vacation_date' => $application->start_date->format('Y-m-d')]);
            }
            $this->sync->syncEmployee($companyId, $detail->employee_id);

            return $detail->fresh();
        });
    }

    public function reject(int $companyId, User $actor, int $applicationId, string $comment, array $options = []): HrLeaveDetail
    {
        if (trim($comment) === '') {
            throw ValidationException::withMessages(['comment' => __('A comment is required when rejecting.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $applicationId, $comment, $options) {
            [$detail, $application] = $this->lock($companyId, $applicationId);
            $this->assertNotInFormApproval($companyId, $applicationId, $options);
            if ($detail->state !== 'requested') {
                throw ValidationException::withMessages(['state' => __('Only a pending request can be rejected.')]);
            }
            $detail->state = 'rejected';
            $detail->save();
            $application->status = 'rejected';
            $application->approved_by = $actor->id;
            $application->approved_at = now();
            $application->approver_comment = trim($comment);
            $application->save();

            return $detail->fresh();
        });
    }

    /**
     * Cancels a pending or approved leave that has not ended. Approved leave: ledger reversed, pending payroll items cancelled
     * (items already used by payroll block the cancel). Hrm only knows pending/approved/rejected, so Hrm shows it as rejected.
     */
    public function cancel(int $companyId, User $actor, int $applicationId, string $reason, array $options = []): HrLeaveDetail
    {
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required to cancel.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $applicationId, $reason, $options) {
            [$detail, $application] = $this->lock($companyId, $applicationId);
            $this->assertNotInFormApproval($companyId, $applicationId, $options);
            if (!in_array($detail->state, ['requested', 'approved'], true) || $detail->returned_at !== null) {
                throw ValidationException::withMessages(['state' => __('This leave can no longer be cancelled.')]);
            }
            if ($detail->state === 'approved') {
                $this->payrollItems->cancelForLeave($companyId, $applicationId);
                $this->balances->reverseTaken($detail, $actor->id, trim($reason));
            }
            $detail->forceFill(['state' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $actor->id, 'cancel_reason' => trim($reason)])->save();
            $application->status = 'rejected';
            $application->approver_comment = 'Cancelled: ' . trim($reason);
            $application->save();
            $this->sync->syncEmployee($companyId, $detail->employee_id);

            return $detail->fresh();
        });
    }

    /** HR section edit on a pending or approved leave. Approved leave: pending payroll items follow the new figures. */
    public function updateHr(int $companyId, User $actor, int $applicationId, array $hr): HrLeaveDetail
    {
        return DB::transaction(function () use ($companyId, $actor, $applicationId, $hr) {
            [$detail, $application] = $this->lock($companyId, $applicationId);
            if (!in_array($detail->state, ['requested', 'approved', 'ended'], true)) {
                throw ValidationException::withMessages(['state' => __('This leave can no longer be edited.')]);
            }
            $detail->fill($this->hrValues($detail, $hr))->save();
            if (in_array($detail->state, ['approved', 'ended'], true)) {
                $this->payrollItems->syncLeaveItems($detail, $actor->id);
            }

            return $detail->fresh();
        });
    }

    /**
     * Old Hrm screen: called from the Hrm status events. Idempotent, creates the sidecar when the leave was made there.
     * Approved -> posts the ledger once. Back to pending/rejected after approval -> reverses it.
     * The expiry block and balance rules are NOT applied here (Hrm decided); an expiry overlap shows as an alert from the sync.
     */
    public function syncFromHrm(LeaveApplication $application): ?HrLeaveDetail
    {
        $companyId = (int) $application->created_by;
        $detail = HrLeaveDetail::forCompany($companyId)->where('leave_application_id', $application->id)->first();
        if (!$detail) {
            $detail = $this->detailFromHrm($companyId, $application);
            if (!$detail) {
                return null;
            }
        }

        return DB::transaction(function () use ($companyId, $application, $detail) {
            $detail = HrLeaveDetail::forCompany($companyId)->where('id', $detail->id)->lockForUpdate()->first();
            if ($application->status === 'approved' && in_array($detail->state, ['requested', 'rejected', 'cancelled'], true)) {
                $detail->forceFill(['state' => 'approved'])->save();
                $this->balances->postTaken($detail, $application, $application->approved_by);
                $this->payrollItems->syncLeaveItems($detail, $application->approved_by);
            } elseif ($application->status === 'approved') {
                $this->balances->postTaken($detail, $application, $application->approved_by);
            } elseif (in_array($application->status, ['pending', 'rejected'], true) && $detail->state === 'approved' && $detail->returned_at === null) {
                $this->payrollItems->cancelForLeave($companyId, $application->id);
                $this->balances->reverseTaken($detail, $application->approved_by, 'Status changed in Hrm');
                $detail->forceFill(['state' => $application->status === 'pending' ? 'requested' : 'rejected'])->save();
            } elseif ($application->status === 'rejected' && $detail->state === 'requested') {
                $detail->forceFill(['state' => 'rejected'])->save();
            }
            $this->sync->syncEmployee($companyId, $detail->employee_id);

            return $detail->fresh();
        });
    }

    /** Sidecar for a leave booked in the old Hrm screen: kind from the leave type's policy, employee from users.id. Null when it cannot be mapped. */
    public function detailFromHrm(int $companyId, LeaveApplication $application): ?HrLeaveDetail
    {
        $employee = Employee::where('created_by', $companyId)->where('user_id', $application->employee_id)->first();
        $kind = $application->leave_type_id ? (new LeavePolicyResolver())->kindForLeaveType($companyId, (int) $application->leave_type_id) : null;
        if (!$employee || !$kind) {
            return null;
        }
        $policy = (new LeavePolicyResolver())->forEmployee($companyId, $employee->id, $kind);
        $days = $application->is_half_day ? 0.5 : (float) $application->total_days;

        return HrLeaveDetail::createForCompany($companyId, [
            'leave_application_id' => $application->id, 'employee_id' => $employee->id, 'kind' => $kind,
            'state' => $application->status === 'approved' ? 'approved' : ($application->status === 'rejected' ? 'rejected' : 'requested'),
            'policy_id' => $policy?->id, 'days' => $kind === 'undertime' ? 0 : $days,
        ], $application->creator_id);
    }

    /** Validated HR section numbers merged with the current ones; one missing figure is the rest of the days. */
    private function hrValues(HrLeaveDetail $detail, array $hr): array
    {
        $out = [];
        foreach (['hr_paid_days', 'hr_unpaid_days', 'hr_unpaid_hours', 'hr_eligible_paid_days'] as $field) {
            if (array_key_exists($field, $hr)) {
                $value = $hr[$field];
                if ($value === null || $value === '') {
                    $out[$field] = null;
                    continue;
                }
                if (!is_numeric($value) || (float) $value < 0) {
                    throw ValidationException::withMessages([$field => __('Enter a number of zero or more.')]);
                }
                $out[$field] = round((float) $value, 2);
            }
        }
        $paid = array_key_exists('hr_paid_days', $out) ? $out['hr_paid_days'] : ($detail->hr_paid_days !== null ? (float) $detail->hr_paid_days : null);
        $unpaid = array_key_exists('hr_unpaid_days', $out) ? $out['hr_unpaid_days'] : ($detail->hr_unpaid_days !== null ? (float) $detail->hr_unpaid_days : null);
        $days = (float) $detail->days;
        if ($paid !== null && $unpaid === null && array_key_exists('hr_paid_days', $out) && !array_key_exists('hr_unpaid_days', $out)) {
            $out['hr_unpaid_days'] = $unpaid = max(round($days - $paid, 2), 0);
        } elseif ($unpaid !== null && $paid === null && array_key_exists('hr_unpaid_days', $out) && !array_key_exists('hr_paid_days', $out)) {
            $out['hr_paid_days'] = $paid = max(round($days - $unpaid, 2), 0);
        }
        if ($paid !== null && $unpaid !== null && round($paid + $unpaid, 2) > $days + 0.001 && $detail->kind !== 'undertime') {
            throw ValidationException::withMessages(['hr_paid_days' => __('Paid and unpaid days cannot add up to more than the :days leave days.', ['days' => $days])]);
        }
        if (isset($out['hr_unpaid_hours']) && $detail->kind === 'undertime' && $detail->undertime_hours !== null && $out['hr_unpaid_hours'] > (float) $detail->undertime_hours + 0.001) {
            throw ValidationException::withMessages(['hr_unpaid_hours' => __('Unpaid hours cannot be more than the undertime hours.')]);
        }

        return $out;
    }
}
