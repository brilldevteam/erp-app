<?php

namespace Workdo\HrAdvanced\Services\Leave;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Models\HrPayrollItem;
use Workdo\HrAdvanced\Services\Money\MoneySettings;
use Workdo\HrAdvanced\Services\Money\SalaryChangeService;
use Workdo\Hrm\Models\LeaveType;

/**
 * Hand-off of leave consequences to payroll (hra_payroll_items). This module never writes to Hrm payroll tables:
 * payroll (once the approved hook exists) reads pending(), subtracts the quantities, then calls markPosted().
 *
 * Which items exist:
 *  - unpaid_days: only when Hrm's own leave type is paid (so Hrm payroll will not deduct it itself). Quantity = all days when the policy
 *    says "unpaid", else the days HR marked unpaid. A leave type that Hrm already treats as unpaid is deducted by Hrm: no item (no double charge).
 *  - undertime_hours: undertime hours that are unpaid (policy "no", or HR marked hours unpaid).
 *  - delay_days: created by RejoinService when the delay treatment is "unpaid".
 *  - ticket_allowance (money, payment): ONE item per approved annual leave whose ticket option is "allowance" and whose amount is above zero
 *    (see syncTicketAllowance). It follows the same cancel rules as the unpaid items: cancelForLeave() cancels it while payroll has not used it.
 *  - salary_adjustment_pay / salary_adjustment_deduct: created by SalaryChangeService, not by a leave. pending() asks it to refresh the
 *    employee's adjustments first (lazy sync), so payroll never reads stale salary-change items.
 */
class PayrollItemService
{
    /** Creates, updates or cancels the unpaid_days / undertime_hours items of one leave from its current HR figures. */
    public function syncLeaveItems(HrLeaveDetail $detail, ?int $actorId = null): void
    {
        $companyId = (int) $detail->created_by;
        $application = $detail->application;
        $policy = $detail->policy_id ? HrLeavePolicy::forCompany($companyId)->find($detail->policy_id) : null;
        $type = $application?->leave_type_id ? LeaveType::where('created_by', $companyId)->find($application->leave_type_id) : null;
        $hrmDeducts = $type && !$type->is_paid;

        $unpaidDays = 0.0;
        $unpaidHours = 0.0;
        if ($detail->kind === 'undertime') {
            $unpaidHours = $policy?->is_paid === 'no' ? (float) $detail->undertime_hours : (float) ($detail->hr_unpaid_hours ?? 0);
        } elseif (!$hrmDeducts) {
            $unpaidDays = $policy?->is_paid === 'no' ? (float) $detail->days : (float) ($detail->hr_unpaid_days ?? 0);
        }

        $date = Carbon::parse($application->start_date)->toDateString();
        $this->upsert($detail, 'unpaid_days', round($unpaidDays, 2), $date, $actorId);
        $this->upsert($detail, 'undertime_hours', round($unpaidHours, 2), $date, $actorId);
        $this->syncTicketAllowance($detail, $actorId);
    }

    /**
     * Ticket allowance of an approved leave -> ONE pending payroll payment (kind ticket_allowance, source leave + detail id).
     * Created only when ticket_option = allowance, the amount is above zero and the leave was not imported history. Re-run safe: a pending
     * item follows the amount and timing, a posted one is never changed, an item whose conditions no longer hold is cancelled.
     * Timing (company setting ticket_pay_timing): advance = due now (period date today, so the current payroll takes it);
     * next_salary = due in the first payroll month that starts after the leave start (period date = first day of the following month).
     */
    public function syncTicketAllowance(HrLeaveDetail $detail, ?int $actorId = null): ?HrPayrollItem
    {
        $companyId = (int) $detail->created_by;
        $amount = $detail->ticket_option === 'allowance' && !$detail->is_imported && in_array($detail->state, ['approved', 'ended'], true)
            ? round((float) $detail->ticket_allowance_amount, 2) : 0.0;
        $live = HrPayrollItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('kind', 'ticket_allowance')
            ->where('status', '!=', 'cancelled')->first();
        if ($live && $live->status === 'posted') {
            return $live;
        }
        if ($amount <= 0) {
            $live?->update(['status' => 'cancelled']);

            return null;
        }
        $start = Carbon::parse($detail->application->start_date)->startOfDay();
        $due = MoneySettings::ticketPayTiming($companyId) === 'advance' ? now()->toDateString() : $start->copy()->addMonthNoOverflow()->startOfMonth()->toDateString();
        if ($live) {
            $live->update(['amount' => $amount, 'period_date' => $due]);

            return $live;
        }

        return HrPayrollItem::createForCompany($companyId, [
            'employee_id' => $detail->employee_id, 'leave_application_id' => $detail->leave_application_id, 'kind' => 'ticket_allowance',
            'quantity' => 1, 'amount' => $amount, 'label' => 'Air ticket allowance', 'source_type' => 'leave', 'source_id' => $detail->id,
            'period_date' => $due, 'status' => 'pending',
        ], $actorId);
    }

    /** One live row per leave + kind. Pending rows follow the quantity; posted rows are never changed. */
    public function upsert(HrLeaveDetail $detail, string $kind, float $quantity, string $periodDate, ?int $actorId = null, ?string $notes = null): ?HrPayrollItem
    {
        $companyId = (int) $detail->created_by;
        $live = HrPayrollItem::forCompany($companyId)->where('leave_application_id', $detail->leave_application_id)->where('kind', $kind)->where('status', '!=', 'cancelled')->first();
        if ($live) {
            if ($live->status === 'posted') {
                return $live;
            }
            if ($quantity <= 0) {
                $live->update(['status' => 'cancelled']);

                return null;
            }
            $live->update(['quantity' => $quantity, 'period_date' => $periodDate]);

            return $live;
        }
        if ($quantity <= 0) {
            return null;
        }

        return HrPayrollItem::createForCompany($companyId, [
            'employee_id' => $detail->employee_id, 'leave_application_id' => $detail->leave_application_id, 'kind' => $kind,
            'quantity' => $quantity, 'period_date' => $periodDate, 'status' => 'pending', 'notes' => $notes,
        ], $actorId);
    }

    /** Cancels pending items of a leave. A leave with posted items cannot be undone here: payroll already used them. */
    public function cancelForLeave(int $companyId, int $applicationId): void
    {
        $items = HrPayrollItem::forCompany($companyId)->where('leave_application_id', $applicationId)->where('status', '!=', 'cancelled')->get();
        if ($items->contains('status', 'posted')) {
            throw ValidationException::withMessages(['state' => __('Payroll has already used this leave. Reverse it in payroll first.')]);
        }
        foreach ($items as $item) {
            $item->update(['status' => 'cancelled']);
        }
    }

    /** @return Collection<int, HrPayrollItem> Items payroll has not used yet, optionally for one employee and up to a date. */
    public function pending(int $companyId, ?int $employeeId = null, Carbon|string|null $upTo = null): Collection
    {
        if ($employeeId) {
            // Lazy sync: salary-change adjustments follow the salary stored on the employee at the moment payroll reads them.
            // Payroll must never fail because of this, so any problem is reported and the stored items are used as they are.
            try {
                app(SalaryChangeService::class)->syncEmployee($companyId, $employeeId);
            } catch (\Throwable $e) {
                report($e);
            }
        }
        return HrPayrollItem::forCompany($companyId)->where('status', 'pending')
            ->when($employeeId, fn ($q) => $q->where('employee_id', $employeeId))
            ->when($upTo, fn ($q) => $q->whereDate('period_date', '<=', Carbon::parse($upTo)->toDateString()))
            ->orderBy('period_date')->orderBy('id')->get();
    }

    /**
     * Pending HR items (unpaid days, delay days, undertime, loan instalments, settlement lines, ticket and salary adjustments) that are due
     * in a payroll's period but were not used by it: employees of that payroll (payroll entries hold the USER id) whose pending items have a
     * period date up to the period end. Used by Hrm to refuse completing/paying a payroll while HR items are still unposted.
     * Delete the payroll and run it again to pick them up. Optionally for one user (a payroll entry's employee_id).
     */
    public function unpostedForPayroll(int $companyId, int $payrollId, Carbon|string $periodEnd, ?int $userId = null): int
    {
        return HrPayrollItem::forCompany($companyId)->where('status', 'pending')
            ->whereDate('period_date', '<=', Carbon::parse($periodEnd)->toDateString())
            ->whereIn('employee_id', function ($q) use ($companyId, $payrollId, $userId) {
                $q->select('e.id')->from('employees as e')
                    ->join('payroll_entries as pe', 'pe.employee_id', '=', 'e.user_id')
                    ->where('pe.payroll_id', $payrollId)->where('e.created_by', $companyId)
                    ->when($userId, fn ($w) => $w->where('pe.employee_id', $userId));
            })->count();
    }

    /** Marks pending items as used by a payroll run. Only this company's pending items change; returns how many. */
    public function markPosted(int $companyId, array $itemIds, int $payrollId): int
    {
        $count = 0;
        foreach (HrPayrollItem::forCompany($companyId)->where('status', 'pending')->whereIn('id', array_map('intval', $itemIds))->get() as $item) {
            $item->update(['status' => 'posted', 'payroll_id' => $payrollId, 'posted_at' => now()]);
            $count++;
        }

        return $count;
    }

    /**
     * Reasons payroll for a period should wait: leaves ending in or before the period whose paid/unpaid split is not filled in by HR
     * (policy "per HR"), or whose return was not recorded (delay unknown). Each entry: {leave_application_id, employee_id, reason}.
     *
     * @return array<int, array{leave_application_id:int, employee_id:int, reason:string}>
     */
    public function blockingForPeriod(int $companyId, Carbon|string $periodStart, Carbon|string $periodEnd): array
    {
        $start = Carbon::parse($periodStart)->toDateString();
        $end = Carbon::parse($periodEnd)->toDateString();
        $blocking = [];
        $details = HrLeaveDetail::forCompany($companyId)->where('state', 'approved')->where('is_imported', false)
            ->whereHas('application', fn ($q) => $q->whereDate('start_date', '<=', $end))
            ->with('application:id,start_date,end_date')->get();
        $policies = HrLeavePolicy::forCompany($companyId)->get()->keyBy('id');
        foreach ($details as $detail) {
            $leaveEnd = $detail->application->end_date->format('Y-m-d');
            $policy = $policies->get($detail->policy_id);
            if ($leaveEnd >= $start && $policy && $policy->is_paid === 'per_hr' && !in_array($detail->kind, ['unpaid'], true)
                && $detail->hr_paid_days === null && $detail->hr_unpaid_days === null && $detail->hr_unpaid_hours === null) {
                $blocking[] = ['leave_application_id' => $detail->leave_application_id, 'employee_id' => $detail->employee_id, 'reason' => 'hr_days_missing'];
            }
            if ($leaveEnd <= $end && $detail->returned_at === null && !in_array($detail->kind, LeaveRequestService::NO_REJOIN, true) && $leaveEnd < now()->toDateString()) {
                $blocking[] = ['leave_application_id' => $detail->leave_application_id, 'employee_id' => $detail->employee_id, 'reason' => 'return_not_recorded'];
            }
        }

        return $blocking;
    }
}
