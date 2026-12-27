<?php

namespace Workdo\Hrm\Services;

use App\Services\Audit\AuditTrail;
use Carbon\Carbon;
use Workdo\Hrm\Models\Allowance;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Models\Deduction;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Models\Loan;
use Workdo\Hrm\Models\Overtime;
use Workdo\Hrm\Models\PayrollEntry;

class PayrollCalculationService
{
    /**
     * Calculate employee allowances with breakdown
     */
    public function calculateAllowances($employee, $basicSalary)
    {
        $allowances = Allowance::where('employee_id', $employee->user_id)
            ->where('created_by', creatorId())
            ->get();
        
        $breakdown = [];
        $total = 0;

        foreach ($allowances as $allowance) {
            $allowanceType = $allowance->allowanceType;
            $name = $allowanceType->name ?? 'Allowance';

            if ($allowance && $allowance->type === 'percentage') {
                $amount = ($basicSalary * $allowance->amount) / 100;
            } else {
                $amount = $allowance->amount;
            }

            // Sum rather than overwrite: two allowances of the same type would
            // otherwise silently drop one from the breakdown while still
            // counting both toward $total, making the itemized list not add
            // up to the displayed total.
            $breakdown[$name] = ($breakdown[$name] ?? 0) + $amount;
            $total += $amount;
        }

        return ['breakdown' => $breakdown, 'total' => $total];
    }

    /**
     * Calculate employee deductions with breakdown
     */
    public function calculateDeductions($employee, $basicSalary)
    {
        $deductions = Deduction::where('employee_id', $employee->user_id)
            ->where('created_by', creatorId())
            ->get();
        
        $breakdown = [];
        $total = 0;

        foreach ($deductions as $deduction) {
            $deductionType = $deduction->deductionType;
            $name = $deductionType->name ?? 'Deduction';

            if ($deduction && $deduction->type === 'percentage') {
                $amount = ($basicSalary * $deduction->amount) / 100;
            } else {
                $amount = $deduction->amount;
            }

            $breakdown[$name] = $amount;
            $total += $amount;
        }

        return ['breakdown' => $breakdown, 'total' => $total];
    }

    /**
     * Get working days between start and end dates excluding weekends and holidays.
     *
     * @param \DateTime|\Carbon\Carbon $startDate
     * @param \DateTime|\Carbon\Carbon $endDate
     * @return array
     */
    public function getWorkingDays($startDate, $endDate)
    {
        $globalSettings = getCompanyAllSetting();
        $workingDaysIndices = json_decode($globalSettings['working_days'] ?? '[]', true);

        if (empty($workingDaysIndices)) {
            return [];
        }

        $startStr = Carbon::parse($startDate->format('Y-m-d'))->format('Y-m-d');
        $endStr = Carbon::parse($endDate->format('Y-m-d'))->format('Y-m-d');

        $holidays = Holiday::where('created_by', creatorId())
            ->whereDate('start_date', '<=', $endStr)
            ->whereDate('end_date', '>=', $startStr)
            ->get(['start_date', 'end_date']);

        $holidayLookup = [];
        foreach ($holidays as $holiday) {
            $current = Carbon::parse($holiday->start_date->format('Y-m-d'));
            $holidayEnd = Carbon::parse($holiday->end_date->format('Y-m-d'));
            while ($current <= $holidayEnd) {
                $holidayLookup[$current->format('Y-m-d')] = true;
                $current->addDay();
            }
        }

        $workingDays = [];
        $currentDate = Carbon::parse($startDate->format('Y-m-d'));
        $end = Carbon::parse($endDate->format('Y-m-d'));

        while ($currentDate <= $end) {
            $dayIndex = (int) $currentDate->format('w');
            $dateStr = $currentDate->format('Y-m-d');

            if (in_array($dayIndex, $workingDaysIndices) && !isset($holidayLookup[$dateStr])) {
                $workingDays[] = $dateStr;
            }

            $currentDate->addDay();
        }

        return $workingDays;
    }

    /**
     * Calculate unpaid-holiday days within a pay period.
     *
     * Holidays are always excluded from the working-days denominator (see
     * getWorkingDays()) so basic_salary already spreads only across actual
     * working days. An unpaid holiday should still cost the employee one
     * day's pay on top of that — it's a deduction, not a denominator change.
     * Only dates that would otherwise be a working day (per company
     * working_days setting) are charged, mirroring how absence/leave
     * deductions only ever apply to working days.
     */
    public function calculateUnpaidHolidays($startDate, $endDate)
    {
        $globalSettings = getCompanyAllSetting();
        $workingDaysIndices = json_decode($globalSettings['working_days'] ?? '[]', true) ?? [];

        if (empty($workingDaysIndices)) {
            return 0;
        }

        $periodStart = Carbon::parse($startDate->format('Y-m-d'));
        $periodEnd = Carbon::parse($endDate->format('Y-m-d'));

        $unpaidHolidays = Holiday::where('created_by', creatorId())
            ->where('is_paid', false)
            ->whereDate('start_date', '<=', $periodEnd->format('Y-m-d'))
            ->whereDate('end_date', '>=', $periodStart->format('Y-m-d'))
            ->get(['start_date', 'end_date']);

        $unpaidHolidayDays = 0;

        foreach ($unpaidHolidays as $holiday) {
            $current = Carbon::parse($holiday->start_date->format('Y-m-d'))->max($periodStart);
            $holidayEnd = Carbon::parse($holiday->end_date->format('Y-m-d'))->min($periodEnd);

            while ($current <= $holidayEnd) {
                $dayIndex = (int) $current->format('w');
                if (in_array($dayIndex, $workingDaysIndices)) {
                    $unpaidHolidayDays++;
                }
                $current->addDay();
            }
        }

        return $unpaidHolidayDays;
    }

    /**
     * Get approved leave applications overlapping the given period.
     */
    public function getApprovedLeaves($employee, $startDate, $endDate)
    {
        return LeaveApplication::with('leave_type')
            ->where('employee_id', $employee->user_id)
            ->where('status', 'approved')
            ->where(function ($query) use ($startDate, $endDate) {
                $query->whereBetween('start_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
                    ->orWhereBetween('end_date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')]);
            })
            ->get();
    }

    /**
     * Calculate a complete attendance and leave summary for a period.
     *
     * This is reused by both payroll runs and the employee profile summary so
     * counts stay consistent across the HRM package.
     */
    public function calculateAttendanceSummary($employee, $startDate, $endDate, $cutoffDate = null)
    {
        $workingDays = $this->getWorkingDays($startDate, $endDate);
        $leaveApplications = $this->getApprovedLeaves($employee, $startDate, $endDate);
        $attendanceData = $this->calculateAttendance($employee, $startDate, $endDate, $workingDays, $leaveApplications, $cutoffDate);
        $leaveData = $this->calculateLeave($employee, $startDate, $endDate, $workingDays, $leaveApplications);

        return array_merge($attendanceData, $leaveData, [
            'working_days' => count($workingDays)
        ]);
    }

    /**
     * Calculate attendance data for payroll period.
     *
     * Attendance counts are computed by iterating over actual working days in the
     * period. Days covered by a full-day approved leave application are skipped
     * here and handled by calculateLeave() to avoid double counting. A half-day
     * leave only covers half the day, so the employee is still expected to clock
     * in for the other half — if there's no attendance for that date at all, the
     * missed half is charged as 0.5 absent day on top of the 0.5 leave day.
     * Missing attendance records on ordinary working days are treated as absent,
     * matching the attendance report.
     */
    public function calculateAttendance($employee, $startDate, $endDate, $workingDays, $leaveApplications, $cutoffDate = null)
    {
        $attendances = Attendance::where('employee_id', $employee->user_id)
            ->whereBetween('date', [$startDate->format('Y-m-d'), $endDate->format('Y-m-d')])
            ->get()
            ->keyBy(function ($attendance) {
                return $attendance->date->format('Y-m-d');
            });

        $presentDays = 0;
        $halfDays = 0;
        $absentDays = 0;

        foreach ($workingDays as $dateStr) {
            // Skip days covered by approved leave - leave is counted separately
            $leave = $leaveApplications->first(function ($leave) use ($dateStr) {
                return $dateStr >= $leave->start_date->format('Y-m-d')
                    && $dateStr <= $leave->end_date->format('Y-m-d');
            });

            if ($leave) {
                if ($leave->is_half_day) {
                    $attendance = $attendances->get($dateStr);
                    if (!$attendance || !$attendance->clock_in) {
                        if ($cutoffDate === null || $dateStr <= $cutoffDate) {
                            $absentDays += 0.5;
                        }
                    } else {
                        // Employee worked the half they weren't on leave for —
                        // credit it as 0.5 present day so present + half + absent
                        // + paid leave + unpaid leave still sums to a full day.
                        // Credited to present_days (not half_days) since
                        // half_days carries its own deduction multiplier and
                        // would otherwise wrongly dock pay for a half they
                        // actually worked.
                        $presentDays += 0.5;
                    }
                }
                continue;
            }

            $attendance = $attendances->get($dateStr);

            if (!$attendance) {
                // Missing attendance records are treated as absent. For live summaries
                // (e.g. employee profile) a cutoff can be supplied so future days are
                // not counted as absent.
                if ($cutoffDate === null || $dateStr <= $cutoffDate) {
                    $absentDays++;
                }
                continue;
            }

            switch ($attendance->status) {
                case 'present':
                    $presentDays++;
                    break;
                case 'half day':
                    $halfDays++;
                    break;
                case 'absent':
                    $absentDays++;
                    break;
            }
        }

        $overtimeHours = $attendances->sum('overtime_hours') ?? 0;
        // Sum the per-day snapshot rather than re-multiplying by the employee's
        // current rate_per_hour, so overtime worked before a rate change is still
        // paid at the rate that was in effect on the day it was actually worked.
        $overtimeAmount = $attendances->sum('overtime_amount') ?? 0;

        return [
            'present_days' => $presentDays,
            'half_days' => $halfDays,
            'absent_days' => $absentDays,
            'overtime_hours' => $overtimeHours,
            'overtime_amount' => $overtimeAmount
        ];
    }

    /**
     * Calculate leave data for payroll period.
     *
     * Uses the validated total_days stored on the leave application (which already
     * excludes non-working days and holidays) and respects the is_half_day flag so
     * half-day leaves contribute 0.5 day. Only working days within the pay period
     * are counted so payroll runs do not pick up days outside their range.
     *
     * Also returns a per-leave-instance breakdown (date, type, half/full,
     * paid/unpaid, deduction) so each individual leave is visible on the
     * payslip, the same way allowances/deductions/loans/overtime already are
     * — otherwise multiple leaves collapse into a single opaque day-count
     * with no way to tell which specific leave contributed to it.
     * $perDaySalary is optional: pass it to get a per-entry deduction amount
     * (used by payroll runs); omit it for summary-only callers that don't
     * need dollar amounts (e.g. the employee profile view).
     */
    public function calculateLeave($employee, $startDate, $endDate, $workingDays, $leaveApplications, $cutoffDate = null, $perDaySalary = null)
    {
        $workingDaysLookup = array_flip($workingDays);
        $paidLeaveDays = 0;
        $unpaidLeaveDays = 0;
        $breakdown = [];

        foreach ($leaveApplications as $leave) {
            $leaveStart = Carbon::parse($leave->start_date->format('Y-m-d'));
            $leaveEnd = Carbon::parse($leave->end_date->format('Y-m-d'));
            $periodStart = Carbon::parse($startDate->format('Y-m-d'));
            $periodEnd = Carbon::parse($endDate->format('Y-m-d'));

            $start = $leaveStart->max($periodStart);
            $end = $leaveEnd->min($periodEnd);

            if ($cutoffDate !== null) {
                $end = $end->min(Carbon::parse($cutoffDate));
            }

            $daysInPeriod = 0;
            $currentDate = $start->copy();

            while ($currentDate <= $end) {
                $dateStr = $currentDate->format('Y-m-d');
                if (isset($workingDaysLookup[$dateStr])) {
                    $daysInPeriod++;
                }
                $currentDate->addDay();
            }

            // The stored total_days already excludes weekends/holidays and handles
            // half-day leaves. Use it only when no cutoff is applied and the entire
            // leave falls inside the period.
            if ($cutoffDate === null && $leaveStart >= $periodStart && $leaveEnd <= $periodEnd && $leave->total_days > 0) {
                $daysInPeriod = (float) $leave->total_days;
                // HR Advanced (approved 2026-12-23): total_days is an integer column, so a leave of 1.5 days is stored as 2.
                // Use the exact figure HR Advanced keeps for this leave application when it has one.
                $daysInPeriod = $this->hrAdvancedExactLeaveDays($leave, $daysInPeriod);
            }

            if ($leave->is_half_day) {
                $daysInPeriod = min($daysInPeriod, 0.5);
            }

            $isPaid = (bool) ($leave->leave_type && $leave->leave_type->is_paid);

            if ($isPaid) {
                $paidLeaveDays += $daysInPeriod;
            } else {
                $unpaidLeaveDays += $daysInPeriod;
            }

            if ($daysInPeriod > 0) {
                $deduction = (!$isPaid && $perDaySalary !== null) ? round($perDaySalary * $daysInPeriod, 2) : 0;

                $breakdown[] = [
                    'date' => $leave->start_date->format('Y-m-d'),
                    'end_date' => $leave->end_date->format('Y-m-d'),
                    'leave_type' => $leave->leave_type->name ?? 'Leave',
                    'is_half_day' => (bool) $leave->is_half_day,
                    'half_day_type' => $leave->half_day_type,
                    'status' => $leave->status,
                    'days' => $daysInPeriod,
                    'is_paid' => $isPaid,
                    'deduction' => $deduction,
                ];
            }
        }

        return [
            'paid_leave_days' => $paidLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Calculate manual overtimes with breakdown
     *
     * Matches any overtime whose active window overlaps the pay period at all
     * (start_date <= periodEnd AND end_date >= periodStart), not just entries
     * whose start/end date literally falls inside this period — otherwise a
     * multi-month overtime entry would only ever be picked up in its boundary
     * months and silently skipped for every period in between.
     */
    public function calculateOvertimes($employee, $basicSalary, $startDate, $endDate)
    {
        $overtimes = Overtime::where('employee_id', $employee->user_id)
            ->where('created_by', creatorId())
            ->where('status', 'active')
            ->where('start_date', '<=', $endDate->format('Y-m-d'))
            ->where('end_date', '>=', $startDate->format('Y-m-d'))
            ->get();

        $breakdown = [];
        $total = 0;
        $totalManualOvertimeHour = 0;

        foreach ($overtimes as $overtime) {
            $name = $overtime->title ?? 'Manual Overtime';
            $amount = $overtime->hours * $overtime->rate;

            $breakdown[$name] = $amount;
            $total += $amount;
            $totalManualOvertimeHour += $overtime->hours;
        }

        return [
            'breakdown' => $breakdown,
            'total' => $total,
            'totalManualOvertimeHour' => $totalManualOvertimeHour
        ];
    }

    /**
     * Calculate loans with breakdown
     *
     * Matches any loan whose active window overlaps the pay period at all
     * (start_date <= periodEnd AND end_date >= periodStart), not just loans
     * whose start/end date literally falls inside this period — otherwise a
     * multi-month loan would only ever be deducted in its boundary months and
     * silently skipped for every period in between.
     */
    public function calculateLoans($employee, $basicSalary, $startDate, $endDate)
    {
        $loans = Loan::with('loanType')
            ->where('employee_id', $employee->user_id)
            ->where('created_by', creatorId())
            ->where('start_date', '<=', $endDate->format('Y-m-d'))
            ->where('end_date', '>=', $startDate->format('Y-m-d'))
            ->get();

        $breakdown = [];
        $total = 0;

        foreach ($loans as $loan) {
            $loanType = $loan->loanType;
            $name = $loanType->name ?? 'Loan';

            if ($loan->type === 'percentage') {
                $amount = ($basicSalary * $loan->amount) / 100;
            } else {
                $amount = $loan->amount;
            }

            $breakdown[$name] = $amount;
            $total += $amount;
        }

        return ['breakdown' => $breakdown, 'total' => $total];
    }

    /** Exact days of a leave application from HR Advanced (hra_leave_details.days), or $fallback when HR Advanced is absent or has no row. */
    private function hrAdvancedExactLeaveDays($leave, float $fallback): float
    {
        static $present = null;
        $present ??= class_exists(\Workdo\HrAdvanced\Models\HrLeaveDetail::class) && \Illuminate\Support\Facades\Schema::hasTable('hra_leave_details');
        if (!$present || empty($leave->id)) {
            return $fallback;
        }
        $days = \Illuminate\Support\Facades\DB::table('hra_leave_details')->where('leave_application_id', $leave->id)->where('created_by', creatorId())->value('days');
        return $days !== null && (float) $days > 0 ? (float) $days : $fallback;
    }

    /**
     * HR Advanced hook (approved 2026-12-21): pending leave consequences the HR Advanced module hands to payroll
     * (unpaid days, delay days, undertime hours). Returns days to deduct, the item ids to mark as used and breakdown rows.
     * Does nothing when the module is not installed or its tables are missing.
     */
    private function hrAdvancedPendingItems($employee, $endDate): array
    {
        $none = ['days' => 0.0, 'ids' => [], 'breakdown' => []];
        if (!class_exists(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
            || !\Illuminate\Support\Facades\Schema::hasTable('hra_payroll_items')) {
            return $none;
        }

        // Undertime is stored in hours; convert with the company's working hours per day (HR Advanced setting, default 8).
        $hoursPerDay = class_exists(\Workdo\HrAdvanced\Services\Money\MoneySettings::class)
            ? \Workdo\HrAdvanced\Services\Money\MoneySettings::hoursPerDay((int) creatorId())
            : 8;
        $labels = ['unpaid_days' => 'Unpaid leave (HR)', 'delay_days' => 'Late return (HR)', 'undertime_hours' => 'Undertime (HR)'];
        $items = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
            ->pending((int) creatorId(), (int) $employee->id, Carbon::parse($endDate->format('Y-m-d')));

        $out = $none;
        foreach ($items as $item) {
            if ($item->amount !== null) {
                continue; // money items (loan instalments, settlement lines) are handled by hrAdvancedMoneyItems()
            }
            $days = $item->kind === 'undertime_hours' ? (float) $item->quantity / $hoursPerDay : (float) $item->quantity;
            if ($days <= 0) {
                continue;
            }
            $out['days'] += $days;
            $out['ids'][] = $item->id;
            $out['breakdown'][] = [
                'date' => $item->period_date->format('Y-m-d'),
                'end_date' => $item->period_date->format('Y-m-d'),
                'leave_type' => $labels[$item->kind] ?? 'HR item',
                'is_half_day' => false,
                'half_day_type' => null,
                'status' => 'approved',
                'days' => round($days, 4),
                'is_paid' => false,
                'deduction' => 0, // filled below once per-day salary is known
            ];
        }

        return $out;
    }

    /**
     * HR Advanced hook (approved 2026-12-22): pending HR money items (loan instalments, settlement lines) up to the pay period end.
     * Deductions go to the loans total, payments to the allowances total. Returns ids to mark as used.
     */
    private function hrAdvancedMoneyItems($employee, $payroll): array
    {
        $none = ['ids' => [], 'deductions' => [], 'payments' => []];
        if (!class_exists(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
            || !\Illuminate\Support\Facades\Schema::hasTable('hra_payroll_items')
            || !\Illuminate\Support\Facades\Schema::hasColumn('hra_payroll_items', 'amount')) {
            return $none;
        }

        $out = $none;
        $items = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
            ->pending((int) creatorId(), (int) $employee->id, Carbon::parse($payroll->pay_period_end));
        foreach ($items as $item) {
            if ($item->amount === null || (float) $item->amount <= 0) {
                continue;
            }
            $label = $item->label ?: ($item->kind === 'loan_instalment' ? 'Loan instalment (HR)' : 'HR item');
            if (in_array($item->kind, \Workdo\HrAdvanced\Models\HrPayrollItem::MONEY_DEDUCTIONS, true)) {
                $out['deductions'][] = ['label' => $label, 'amount' => (float) $item->amount];
                $out['ids'][] = $item->id;
            } elseif (in_array($item->kind, \Workdo\HrAdvanced\Models\HrPayrollItem::MONEY_PAYMENTS, true)) {
                $out['payments'][] = ['label' => $label, 'amount' => (float) $item->amount];
                $out['ids'][] = $item->id;
            }
        }

        return $out;
    }

    /**
     * HR Advanced hook (approved 2026-12-22): the working days of the pay period on which the employee is employed
     * (joining date / last working day). Returns the full list when HR Advanced is absent or nothing applies.
     */
    private function hrAdvancedEmployedDays($employee, $workingDays, $startDate, $endDate): array
    {
        if (!class_exists(\Workdo\HrAdvanced\Services\Exit\EmploymentWindow::class)) {
            return $workingDays;
        }
        try {
            $window = app(\Workdo\HrAdvanced\Services\Exit\EmploymentWindow::class)->forPeriod(
                (int) creatorId(), (int) $employee->id, Carbon::parse($startDate->format('Y-m-d')), Carbon::parse($endDate->format('Y-m-d'))
            );
        } catch (\Throwable $e) {
            return $workingDays;
        }
        $from = $window['start']->format('Y-m-d');
        $to = $window['end']->format('Y-m-d');

        return array_values(array_filter($workingDays, function ($day) use ($from, $to) {
            $d = $day instanceof \DateTimeInterface ? $day->format('Y-m-d') : substr((string) $day, 0, 10);

            return $d >= $from && $d <= $to;
        }));
    }

    /**
     * Calculate complete payroll entry for employee
     */
    public function processEmployeePayroll($payroll, $employee, $workingDays, $startDate, $endDate, $runDate = null, $dataCutoffEnd = null)
    {
        $basicSalary = $employee->basic_salary ?? 0;
        $workingDaysCount = count($workingDays);
        $perDaySalary = $workingDaysCount > 0 ? $basicSalary / $workingDaysCount : 0;

        // HR Advanced pro-rata (approved 2026-12-22): days before joining / after the last working day are unpaid and are not
        // counted as absent. Per-day salary stays basic / all working days of the period.
        $employedDays = $this->hrAdvancedEmployedDays($employee, $workingDays, $startDate, $endDate);
        $daysOutsideEmployment = $workingDaysCount - count($employedDays);
        $workingDays = $employedDays;
        // Not employed at all in this period (left before it): no payslip, unless HR money items (loan, settlement) are waiting.
        if ($workingDaysCount > 0 && $daysOutsideEmployment >= $workingDaysCount && empty($this->hrAdvancedMoneyItems($employee, $payroll)['ids'])) {
            return;
        }

        $runDate = $runDate ?? now()->format('Y-m-d');
        // Missing attendance records are only treated as absent for completed days
        // (before the payroll run date). The run date itself is excluded because
        // attendance may not yet be finalized.
        $absentCutoffDate = Carbon::parse($runDate)->subDay()->format('Y-m-d');

        $leaveApplications = $this->getApprovedLeaves($employee, $startDate, $endDate);

        // Calculate all components
        $allowanceData = $this->calculateAllowances($employee, $basicSalary);
        $deductionData = $this->calculateDeductions($employee, $basicSalary);
        $manualOvertimeData = $this->calculateOvertimes($employee, $basicSalary, $startDate, $endDate);
        $loanData = $this->calculateLoans($employee, $basicSalary, $startDate, $endDate);
        $attendanceData = $this->calculateAttendance($employee, $startDate, $endDate, $workingDays, $leaveApplications, $absentCutoffDate);
        $leaveData = $this->calculateLeave($employee, $startDate, $endDate, $workingDays, $leaveApplications, $runDate, $perDaySalary);
        $unpaidHolidayDays = $this->calculateUnpaidHolidays($startDate, $endDate);

        // Extract data
        $allowancesBreakdown = $allowanceData['breakdown'];
        $totalAllowances = $allowanceData['total'];
        // Part-period employment: allowances are paid for the employed share of the period only.
        if ($daysOutsideEmployment > 0 && $workingDaysCount > 0) {
            $employedShare = count($employedDays) / $workingDaysCount;
            foreach ($allowancesBreakdown as $name => $amount) {
                $allowancesBreakdown[$name] = round($amount * $employedShare, 2);
            }
            $totalAllowances = round($totalAllowances * $employedShare, 2);
        }

        $deductionsBreakdown = $deductionData['breakdown'];
        $totalDeductions = $deductionData['total'];

        $manualOvertimesBreakdown = $manualOvertimeData['breakdown'];
        $totalManualOvertimes = $manualOvertimeData['total'];
        $totalManualOvertimeHour = $manualOvertimeData['totalManualOvertimeHour'];

        $loansBreakdown = $loanData['breakdown'];
        $totalLoans = $loanData['total'];

        $presentDays = $attendanceData['present_days'];
        $halfDays = $attendanceData['half_days'];
        $absentDays = $attendanceData['absent_days'];
        $overtimeHours = $attendanceData['overtime_hours'];
        $overtimeAmount = $attendanceData['overtime_amount'];

        $paidLeaveDays = $leaveData['paid_leave_days'];
        $unpaidLeaveDays = $leaveData['unpaid_leave_days'];
        $leaveBreakdown = $leaveData['breakdown'];

        // HR Advanced items (unpaid/delay days, undertime) count as extra unpaid leave days.
        $hrItems = $this->hrAdvancedPendingItems($employee, $endDate);
        if ($hrItems['days'] > 0) {
            $unpaidLeaveDays += $hrItems['days'];
            foreach ($hrItems['breakdown'] as $row) {
                $row['deduction'] = round($perDaySalary * $row['days'], 2);
                $leaveBreakdown[] = $row;
            }
        }

        if ($daysOutsideEmployment > 0) {
            $unpaidLeaveDays += $daysOutsideEmployment;
            $leaveBreakdown[] = [
                'date' => $startDate->format('Y-m-d'), 'end_date' => $endDate->format('Y-m-d'), 'leave_type' => 'Not employed (HR)',
                'is_half_day' => false, 'half_day_type' => null, 'status' => 'approved', 'days' => round($daysOutsideEmployment, 4),
                'is_paid' => false, 'deduction' => round($perDaySalary * $daysOutsideEmployment, 2),
            ];
        }

        // HR Advanced money items: loan instalments / settlement deductions and settlement payments.
        $hrMoney = $this->hrAdvancedMoneyItems($employee, $payroll);
        foreach ($hrMoney['deductions'] as $row) {
            $key = $row['label'];
            while (isset($loansBreakdown[$key])) {
                $key .= ' +';
            }
            $loansBreakdown[$key] = $row['amount'];
            $totalLoans += $row['amount'];
        }
        foreach ($hrMoney['payments'] as $row) {
            $key = $row['label'];
            while (isset($allowancesBreakdown[$key])) {
                $key .= ' +';
            }
            $allowancesBreakdown[$key] = $row['amount'];
            $totalAllowances += $row['amount'];
        }
        $hrItems['ids'] = array_merge($hrItems['ids'], $hrMoney['ids']);

        // Calculate final salary
        $totalAllOverTimeHours = $totalManualOvertimeHour + $overtimeHours;
        $totalEarnings = $basicSalary + $totalAllowances + $totalManualOvertimes;
        
        $halfDayDeduction = $perDaySalary * ($halfDays * 0.5);
        $absentDayDeduction = $perDaySalary * $absentDays;
        $unpaidLeaveDeduction = $perDaySalary * $unpaidLeaveDays;
        $unpaidHolidayDeduction = $perDaySalary * $unpaidHolidayDays;
        $totalLeaveSalaryDeductions = $unpaidLeaveDeduction + $halfDayDeduction + $absentDayDeduction + $unpaidHolidayDeduction;
        
        $totalAllDeductions = $totalDeductions + $totalLoans;
        $grossPay = $totalEarnings - $totalLeaveSalaryDeductions + $overtimeAmount;
        $netPay = $grossPay - $totalAllDeductions;

        // Create payroll entry (and mark the HR Advanced items as used, in the same transaction)
        \Illuminate\Support\Facades\DB::transaction(function () use (
            $payroll, $employee, $basicSalary, $totalAllowances, $totalDeductions, $totalLoans, $grossPay, $netPay, $perDaySalary,
            $workingDaysCount, $presentDays, $halfDays, $halfDayDeduction, $absentDays, $absentDayDeduction, $paidLeaveDays,
            $unpaidLeaveDays, $unpaidLeaveDeduction, $unpaidHolidayDays, $unpaidHolidayDeduction, $totalManualOvertimeHour,
            $totalManualOvertimes, $overtimeHours, $overtimeAmount, $totalAllOverTimeHours, $allowancesBreakdown, $deductionsBreakdown,
            $manualOvertimesBreakdown, $loansBreakdown, $leaveBreakdown, $hrItems
        ) {
        // Re-check the HR Advanced items under a lock: a concurrent run or a cancelled item must not be deducted twice.
        if (!empty($hrItems['ids'])) {
            $stillPending = \Workdo\HrAdvanced\Models\HrPayrollItem::forCompany((int) creatorId())->where('status', 'pending')
                ->whereIn('id', $hrItems['ids'])->lockForUpdate()->count();
            if ($stillPending !== count($hrItems['ids'])) {
                throw new \RuntimeException(__('HR leave items changed while payroll was running. Please run payroll again.'));
            }
        }
        app(AuditTrail::class)->created(fn () => PayrollEntry::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $employee->user_id,
            'basic_salary' => $basicSalary,
            'total_allowances' => $totalAllowances,
            'total_deductions' => $totalDeductions,
            'total_loans' => $totalLoans,
            'gross_pay' => $grossPay,
            'net_pay' => $netPay,
            'per_day_salary' => $perDaySalary,

            // Days
            'working_days' => $workingDaysCount,
            'present_days' => $presentDays,
            'half_days' => $halfDays,
            'half_day_deduction' => $halfDayDeduction,
            'absent_days' => $absentDays,
            'absent_day_deduction' => $absentDayDeduction,
            'paid_leave_days' => $paidLeaveDays,
            'unpaid_leave_days' => $unpaidLeaveDays,
            'unpaid_leave_deduction' => $unpaidLeaveDeduction,
            'unpaid_holiday_days' => $unpaidHolidayDays,
            'unpaid_holiday_deduction' => $unpaidHolidayDeduction,

            // OverTime
            'manual_overtime_hours' => $totalManualOvertimeHour,
            'total_manual_overtimes' => $totalManualOvertimes,
            'attendance_overtime_hours' => $overtimeHours,
            'attendance_overtime_rate' => $employee->rate_per_hour ?? 0,
            'attendance_overtime_amount' => $overtimeAmount,
            'overtime_hours' => $totalAllOverTimeHours,

            // Breakdown JSONs
            'allowances_breakdown' => $allowancesBreakdown,
            'deductions_breakdown' => $deductionsBreakdown,
            'manual_overtimes_breakdown' => $manualOvertimesBreakdown,
            'loans_breakdown' => $loansBreakdown,
            'leave_breakdown' => $leaveBreakdown,

            'creator_id' => auth()->id(),
            'created_by' => creatorId(),
        ]));

        if (!empty($hrItems['ids'])) {
            $posted = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)->markPosted((int) creatorId(), $hrItems['ids'], (int) $payroll->id);
            if ($posted !== count($hrItems['ids'])) {
                throw new \RuntimeException(__('HR leave items changed while payroll was running. Please run payroll again.'));
            }
        }
        });
    }
}
