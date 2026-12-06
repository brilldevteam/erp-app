<?php

namespace Workdo\Hrm\Services;

use Carbon\Carbon;
use Workdo\Hrm\Models\Shift;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\LeaveApplication;

class AttendanceCalculationService
{
    private const LATE_THRESHOLD_MINUTES = 0;
    private const EARLY_THRESHOLD_MINUTES = 0;
    private const DEFAULT_WORKING_HOURS = 8;

    /**
     * Parse time string to Carbon instance
     */
    public function parseTime($time)
    {
        if (!$time) return null;
        try {
            if (strlen($time) === 8) {
                return Carbon::createFromFormat('H:i:s', $time);
            }
            if (strlen($time) === 5) {
                return Carbon::createFromFormat('H:i:s', $time . ':00');
            }
            return Carbon::parse($time);
        } catch (\Exception $e) {
            return null;
        }
    }

    /**
     * Calculate break duration in minutes
     */
    private function breakDuration($shift)
    {
        $breakStart = $this->parseTime($shift->break_start_time);
        $breakEnd = $this->parseTime($shift->break_end_time);

        if (!$breakStart || !$breakEnd) return 0;

        if ($breakEnd->lt($breakStart)) {
            $breakEnd->addDay();
        }
        return abs($breakEnd->diffInMinutes($breakStart));
    }

    /**
     * Calculate total working and break hours
     */
    public function calculateTotalHours($clockIn, $clockOut, $shift)
    {
        if (!$clockIn || !$clockOut) {
            return ['total_working_hours' => 0, 'total_break_hours' => 0];
        }

        $clockInTime = $this->parseTime($clockIn);
        $clockOutTime = $this->parseTime($clockOut);

        if (!$clockInTime || !$clockOutTime) {
            return ['total_working_hours' => 0, 'total_break_hours' => 0];
        }

        if ($clockOutTime->lt($clockInTime)) {
            $clockOutTime->addDay();
        }

        $totalMinutes = abs($clockOutTime->diffInMinutes($clockInTime));
        $breakMinutes = $this->calculateBreakMinutes($clockInTime, $clockOutTime, $shift);

        $workingMinutes = max(0, $totalMinutes - $breakMinutes);
        $calculatedHours = round($workingMinutes / 60, 2);
        $totalBreakHour = round($breakMinutes / 60, 2);

        return [
            'total_working_hours' => $calculatedHours ?? 0,
            'total_break_hours' => $totalBreakHour ?? 0,
        ];
    }

    /**
     * Calculate break minutes within clock in/out period
     */
    private function calculateBreakMinutes($clockInTime, $clockOutTime, $shift)
    {
        if (!$shift || !$shift->break_start_time || !$shift->break_end_time) {
            return 0;
        }

        $breakStart = $this->parseTime($shift->break_start_time);
        $breakEnd = $this->parseTime($shift->break_end_time);

        if (!$breakStart || !$breakEnd) {
            return 0;
        }

        if ($breakEnd->lt($breakStart)) {
            $breakEnd->addDay();
        }

        // Align the break window to the shift's overnight span (e.g. shift starts
        // 22:00, break at 02:00 the next calendar time-of-day) — anchored on the
        // shift's own start time, not the clock-in, so a same-day shift with a
        // mid-break clock-in/out isn't mistaken for an overnight wrap.
        $shiftStartTime = $shift->start_time ? $this->parseTime($shift->start_time) : null;
        if ($shiftStartTime && $breakStart->lt($shiftStartTime)) {
            $breakStart->addDay();
            $breakEnd->addDay();
        }

        if ($clockInTime->lte($breakStart) && $clockOutTime->gte($breakEnd)) {
            return $this->breakDuration($shift);
        } elseif ($clockInTime->lte($breakStart) && $clockOutTime->gt($breakStart) && $clockOutTime->lte($breakEnd)) {
            return abs($clockOutTime->diffInMinutes($breakStart));
        } elseif ($clockInTime->gt($breakStart) && $clockInTime->lt($breakEnd) && $clockOutTime->gte($breakEnd)) {
            return abs($breakEnd->diffInMinutes($clockInTime));
        }

        return 0;
    }

    /**
     * Calculate overtime hours beyond shift end time
     */
    public function calculateOvertimeHours($clockIn, $clockOut, $shift)
    {
        if (!$clockOut || !$shift || !$shift->end_time) {
            return 0;
        }

        $clockOutTime = $this->parseTime($clockOut);
        $shiftEndTime = $this->parseTime($shift->end_time);
        $shiftStartTime = $shift->start_time ? $this->parseTime($shift->start_time) : null;
        $clockInTime = $clockIn ? $this->parseTime($clockIn) : null;

        if (!$clockOutTime || !$shiftEndTime) {
            return 0;
        }

        if ($shiftStartTime && $shiftEndTime->lt($shiftStartTime)) {
            $shiftEndTime->addDay();
        }

        if ($clockInTime && $clockOutTime->lt($clockInTime)) {
            $clockOutTime->addDay();
        }

        $overtimeMinutes = $shiftEndTime->diffInMinutes($clockOutTime, false);
        return round(max(0, $overtimeMinutes) / 60, 2);
    }

    /**
     * Calculate late and early exit flags
     *
     * $halfDayType narrows the expected shift window for an approved half-day leave:
     * 'before' = employee is off until after break, so lateness is judged from break end.
     * 'after'  = employee leaves at break, so earliness is judged against break start.
     */
    public function calculateLateEarlyFlags($clockIn, $clockOut, $shift, $halfDayType = null)
    {
        $isLate = false;
        $isEarly = false;

        if (!$shift) {
            return ['is_late' => $isLate, 'is_early' => $isEarly];
        }

        $shift = is_object($shift) ? $shift : Shift::where('id', $shift)->where('created_by', creatorId())->first();

        if (!$shift) {
            return ['is_late' => $isLate, 'is_early' => $isEarly];
        }

        $clockInTime = $clockIn ? $this->parseTime($clockIn) : null;
        $clockOutTime = $clockOut ? $this->parseTime($clockOut) : null;
        $shiftStartTime = $shift->start_time ? $this->parseTime($shift->start_time) : null;
        $shiftEndTime = $shift->end_time ? $this->parseTime($shift->end_time) : null;

        if ($halfDayType === 'before' && $shift->break_end_time) {
            $breakEndTime = $this->parseTime($shift->break_end_time);
            if ($breakEndTime) {
                $shiftStartTime = $breakEndTime;
            }
        } elseif ($halfDayType === 'after' && $shift->break_start_time) {
            $breakStartTime = $this->parseTime($shift->break_start_time);
            if ($breakStartTime) {
                $shiftEndTime = $breakStartTime;
            }
        }

        if ($clockInTime && $shiftStartTime) {
            $lateMinutes = $shiftStartTime->diffInMinutes($clockInTime, false);
            if ($lateMinutes > self::LATE_THRESHOLD_MINUTES) {
                $isLate = true;
            }
        }

        if ($clockOutTime && $shiftEndTime && $shiftStartTime) {
            if ($shiftEndTime->lt($shiftStartTime)) {
                $shiftEndTime->addDay();
            }

            if ($clockInTime && $clockOutTime->lt($clockInTime)) {
                $clockOutTime->addDay();
            }

            $earlyMinutes = $clockOutTime->diffInMinutes($shiftEndTime, false);
            if ($earlyMinutes > self::EARLY_THRESHOLD_MINUTES) {
                $isEarly = true;
            }
        }

        return ['is_late' => $isLate, 'is_early' => $isEarly];
    }

    /**
     * Get working hours from shift
     */
    public function getWorkingHour($shift)
    {
        if (!$shift) return self::DEFAULT_WORKING_HOURS;

        $start = $this->parseTime($shift->start_time);
        $end = $this->parseTime($shift->end_time);

        if (!$start || !$end) return self::DEFAULT_WORKING_HOURS;

        if ($end->lt($start)) {
            $end->addDay();
        }

        $breakDuration = $this->breakDuration($shift);
        $totalMinutes = abs($end->diffInMinutes($start)) - $breakDuration;

        return round(max(0, $totalMinutes) / 60, 2);
    }

    /**
     * Get the half_day_type ('before'|'after') of the approved half-day leave
     * covering this date for this employee, or null if none applies.
     */
    public function getHalfDayLeaveType($date, $employeeId)
    {
        $date = $date instanceof \DateTime ? $date : Carbon::parse($date);

        $leave = LeaveApplication::where('created_by', creatorId())
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->where('is_half_day', true)
            ->orderByDesc('id')
            ->first();

        return $leave ? $leave->half_day_type : null;
    }

    /**
     * Check whether a clock-in time falls inside the half-day the employee is
     * approved to be on leave for, so a self-service punch can be blocked.
     * Returns an error message string, or null if clocking in is allowed.
     * Requires the shift to have a break window configured — without one
     * there's no defined boundary between the "leave half" and "work half".
     */
    public function validateClockInAgainstHalfDayLeave($date, $employeeId, $clockIn, $shift)
    {
        $halfDayType = $this->getHalfDayLeaveType($date, $employeeId);
        if (!$halfDayType) {
            return null;
        }

        $shift = is_object($shift) ? $shift : ($shift ? Shift::where('id', $shift)->where('created_by', creatorId())->first() : null);
        if (!$shift || !$shift->break_start_time || !$shift->break_end_time) {
            return null;
        }

        $clockInTime = $this->parseTime($clockIn);
        if (!$clockInTime) {
            return null;
        }

        if ($halfDayType === 'before') {
            $breakEnd = $this->parseTime($shift->break_end_time);
            if ($breakEnd && $clockInTime->lt($breakEnd)) {
                return __('You are on approved half-day leave for the first half of the day. You can clock in only after :time.', ['time' => $breakEnd->format('h:i A')]);
            }
        } elseif ($halfDayType === 'after') {
            $breakStart = $this->parseTime($shift->break_start_time);
            if ($breakStart && $clockInTime->gte($breakStart)) {
                return __('You are on approved half-day leave for the second half of the day. You must clock in before :time.', ['time' => $breakStart->format('h:i A')]);
            }
        }

        return null;
    }

    /**
     * Determine final attendance status considering all factors
     * 
     * Status Priority (first match wins):
     * 1. FUTURE - Date after today
     * 2. HOLIDAY - Company holiday
     * 3. DAY OFF - Non-working day
     * 4. ON LEAVE - Full-day approved leave
     * 5. PENDING - Clocked in, not clocked out
     * 6. ABSENT - No clock in
     * 7. HALF DAY (leave) - Approved half-day leave
     * 8. LATE - Clocked in after shift start time
     * 9. OVERTIME - Worked beyond shift end AND worked full shift hours
     * 10. EARLY - Clocked out early AND incomplete hours
     * 11. DEFAULT - Present/Half Day/Absent (based on hours worked)
     */
    public function determineAttendanceStatus($date, $employeeId, $clockIn, $clockOut, $shift, $totalHour = null, $standardHours = null)
    {
        $creatorId = creatorId();
        $date = $date instanceof \DateTime ? $date : Carbon::parse($date);
        $today = Carbon::now()->startOfDay();

        // 1. FUTURE - Any date after today
        if ($date->isAfter($today)) {
            return 'future';
        }

        // 2. HOLIDAY - Check for holidays
        $isHoliday = Holiday::where('created_by', $creatorId)
            ->where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->exists();

        if ($isHoliday) {
            return 'holiday';
        }

        // 3. DAY OFF - Check for non-working day
        $workingDays = getCompanyAllSetting($creatorId)['working_days'] ?? '';
        $workingDaysArray = json_decode($workingDays, true) ?? [];
        $isWorkingDay = in_array($date->dayOfWeek, $workingDaysArray);

        if (!$isWorkingDay) {
            return 'day_off';
        }

        // 4. ON LEAVE - Check for full day leave
        $isOnLeave = LeaveApplication::where('created_by', $creatorId)
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->where(function($q) {
                $q->where('is_half_day', false)->orWhereNull('is_half_day');
            })
            ->exists();

        if ($isOnLeave) {
            return 'on_leave';
        }

        // 5. PENDING - Clocked in but not out
        if ($clockIn && !$clockOut) {
            return 'pending';
        }

        // 6. ABSENT - No clock in/out record
        if (!$clockIn) {
            return 'absent';
        }

        // Calculate working hours if not provided
        if ($totalHour === null) {
            $totalHourData = $this->calculateTotalHours($clockIn, $clockOut, $shift);
            $totalHour = $totalHourData['total_working_hours'];
        }

        if ($standardHours === null && $shift) {
            $standardHours = $this->getWorkingHour($shift);
        }
        $standardHours = $standardHours ?? self::DEFAULT_WORKING_HOURS;

        // 7. HALF DAY (leave) - Check for half-day approved leave
        $isHalfDayLeave = LeaveApplication::where('created_by', $creatorId)
            ->where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->where('start_date', '<=', $date->toDateString())
            ->where('end_date', '>=', $date->toDateString())
            ->where('is_half_day', true)
            ->exists();

        if ($isHalfDayLeave) {
            return 'half_day';
        }

        // Calculate flags for LATE/EARLY/OVERTIME checks
        $lateEarlyFlags = $this->calculateLateEarlyFlags($clockIn, $clockOut, $shift);

        // 8. OVERTIME - Worked beyond shift end time AND worked full shift hours (check before LATE)
        if ($clockOut) {
            $overtimeHours = $this->calculateOvertimeHours($clockIn, $clockOut, $shift);
            if ($overtimeHours > 0 && $totalHour >= $standardHours) {
                return 'overtime';
            }
        }

        $halfDayThreshold = $standardHours / 2;

        // 9. LATE - Clocked in after shift start time. Only a minor shortfall
        // (still worked at least half the shift) gets labeled 'late' (maps to
        // present, no deduction) — a severe shortfall must fall through to the
        // hours-based half_day/absent classification below regardless of cause,
        // otherwise someone who clocks in hours late and leaves on time would
        // be marked fully present with zero deduction no matter how little they worked.
        if ($lateEarlyFlags['is_late'] && $totalHour < $standardHours && $totalHour >= $halfDayThreshold) {
            return 'late';
        }

        // 10. EARLY - Clocked out early. Same reasoning as LATE above.
        if ($lateEarlyFlags['is_early'] && $totalHour < $standardHours && $totalHour >= $halfDayThreshold) {
            return 'early';
        }

        // 11. DEFAULT - Determine status from working hours alone
        // This handles: PRESENT, HALF DAY (time-based), ABSENT
        if ($totalHour >= $standardHours) {
            return 'present';
        }

        return $totalHour >= $halfDayThreshold ? 'half_day' : 'absent';
    }

    /**
     * Calculate complete attendance data
     */
    public function calculateAttendanceData($clockIn, $clockOut, $shift, $employee, $date = null, $employeeId = null)
    {
        // Load shift if provided as ID
        $shift = is_object($shift) ? $shift : ($shift ? Shift::where('id', $shift)->where('created_by', creatorId())->first() : null);

        // Calculate total hours worked
        $totalHourData = $this->calculateTotalHours($clockIn, $clockOut, $shift);
        $totalHour = $totalHourData['total_working_hours'];

        // Get standard working hours for this shift
        $standardHours = ($shift && $this->getWorkingHour($shift) > 0) ? $this->getWorkingHour($shift) : self::DEFAULT_WORKING_HOURS;

        // Calculate overtime hours - Use fallback if primary calculation returns 0
        $overtimeHours = $this->calculateOvertimeHours($clockIn, $clockOut, $shift);
        if ($overtimeHours == 0) {
            // Fallback: Calculate overtime from total hours minus standard hours
            $overtimeHours = max(0, round($totalHour - $standardHours, 2));
        }

        // Calculate overtime amount based on employee rate
        $overtimeAmount = 0;
        if ($overtimeHours > 0 && $employee) {
            $ratePerHour = $employee->rate_per_hour ?? 0;
            if ($ratePerHour > 0) {
                $overtimeAmount = round($overtimeHours * $ratePerHour, 2);
            }
        }

        // Set default date and employee ID if not provided
        $date = $date ?? now();
        $employeeId = $employeeId ?? ($employee ? $employee->user_id : null);

        // Determine final attendance status
        $status = $this->determineAttendanceStatus(
            $date,
            $employeeId,
            $clockIn,
            $clockOut,
            $shift,
            $totalHour,
            $standardHours
        );

        // Get late/early flags
        $halfDayType = $employeeId ? $this->getHalfDayLeaveType($date, $employeeId) : null;
        $lateEarlyFlags = $this->calculateLateEarlyFlags($clockIn, $clockOut, $shift, $halfDayType);

        return [
            'total_hour' => $totalHourData,
            'overtime_hours' => $overtimeHours,
            'overtime_amount' => $overtimeAmount,
            'status' => $status,
            'is_late' => $lateEarlyFlags['is_late'],
            'is_early' => $lateEarlyFlags['is_early'],
        ];
    }
}
