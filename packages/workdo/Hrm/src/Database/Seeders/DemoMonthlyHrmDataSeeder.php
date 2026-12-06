<?php

namespace Workdo\Hrm\Database\Seeders;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Workdo\Hrm\Models\Allowance;
use Workdo\Hrm\Models\AllowanceType;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Models\Deduction;
use Workdo\Hrm\Models\DeductionType;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\HolidayType;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Models\LeaveType;
use Workdo\Hrm\Models\Loan;
use Workdo\Hrm\Models\LoanType;
use Workdo\Hrm\Models\Overtime;
use Workdo\Hrm\Services\AttendanceCalculationService;

// php artisan tinker --execute="(new Workdo\Hrm\Database\Seeders\DemoMonthlyHrmDataSeeder())->run(null, 5, 2026);"
// php artisan tinker --execute="(new Workdo\Hrm\Database\Seeders\DemoMonthlyHrmDataSeeder())->run(123, 5, 2026);"

/**
 * Standalone demo-data seeder for one month of HRM activity, built to exercise
 * every payroll edge case fixed/discussed during development: paid/unpaid
 * holidays, all 3 leave statuses, all 4 half-day-leave combinations (paid vs
 * unpaid × worked vs no-show), night-shift break handling, attendance
 * present/late/overtime/half-day/absence, and Set Salary allowances/
 * deductions/loans (incl. a multi-month loan to exercise the date-overlap
 * fix)/manual overtime (incl. an expired one that must NOT reach payroll).
 *
 * NOT registered in HrmDatabaseSeeder — run it manually, e.g.:
 *
 *   php artisan db:seed --class="Workdo\Hrm\Database\Seeders\DemoMonthlyHrmDataSeeder"
 *
 * Or for a specific month/year via tinker:
 *
 *   (new Workdo\Hrm\Database\Seeders\DemoMonthlyHrmDataSeeder())->run(null, 5, 2026);
 *
 * Unlike the other Demo*Seeder classes (which skip entirely if any data
 * already exists), this one is meant to be re-run for the same month: it
 * first removes whatever it previously generated for that month/employee set,
 * then regenerates it — safe to re-run after changing payroll logic.
 */
class DemoMonthlyHrmDataSeeder extends Seeder
{
    private AttendanceCalculationService $attendanceService;

    /**
     * Maps the rich status returned by AttendanceCalculationService to the
     * attendances.status DB enum ('present', 'half day', 'absent') — mirrors
     * AttendanceController::mapStatusToDbEnum().
     */
    private const STATUS_DB_MAP = [
        'future' => 'present',
        'holiday' => 'present',
        'day_off' => 'present',
        'on_leave' => 'present',
        'half_day' => 'half day',
        'pending' => 'present',
        'late' => 'present',
        'early' => 'present',
        'overtime' => 'present',
        'present' => 'present',
        'absent' => 'absent',
    ];

    /**
     * @param int|null $userId Company (creator) user id. Defaults to the demo company user.
     * @param int|null $month  Target month (1-12). Defaults to the current month.
     * @param int|null $year   Target year. Defaults to the current year.
     */
    public function run($userId = null, $month = null, $year = null): void
    {
        $userId = $userId ?? optional(User::where('email', 'company@example.com')->first())->id;

        if (!$userId || !is_numeric($userId)) {
            return;
        }

        $companyUser = User::find($userId);
        if (!$companyUser) {
            return;
        }

        // The month this run generates data for — defaults to "this month".
        $targetMonth = $month ?? Carbon::now()->month;
        $targetYear = $year ?? Carbon::now()->year;

        $this->attendanceService = new AttendanceCalculationService();

        // calculateAttendanceData() / determineAttendanceStatus() resolve the
        // company via creatorId(), which reads the authenticated user. Seeders
        // run outside any request/session, so log in as the target company
        // for the duration of this run and restore whatever was there before.
        $previousUser = Auth::user();
        Auth::login($companyUser);

        try {
            $this->seedMonth($userId, $targetMonth, $targetYear);
        } finally {
            if ($previousUser) {
                Auth::login($previousUser);
            } else {
                Auth::logout();
            }
        }
    }

    private function seedMonth($userId, $month, $year): void
    {
        $startOfMonth = Carbon::create($year, $month, 1)->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        $employees = Employee::where('created_by', $userId)
            ->whereHas('user')
            ->with(['user', 'shiftData'])
            ->get();

        if ($employees->isEmpty()) {
            return;
        }

        $this->clearExistingMonthData($userId, $employees, $startOfMonth, $endOfMonth);

        $holidayDates = $this->seedHolidays($userId, $startOfMonth, $endOfMonth);
        $noShowDates = $this->seedLeaveApplications($userId, $employees, $startOfMonth, $endOfMonth, $holidayDates);
        $this->seedAttendances($userId, $employees, $startOfMonth, $endOfMonth, $holidayDates, $noShowDates);
        $this->seedSetSalaryData($userId, $employees, $startOfMonth, $endOfMonth);
    }

    /**
     * Remove whatever this seeder previously generated for this month/employee
     * set, so re-running for the same month doesn't accumulate duplicates.
     */
    private function clearExistingMonthData($userId, $employees, Carbon $startOfMonth, Carbon $endOfMonth): void
    {
        $employeeIds = $employees->pluck('user_id')->filter()->values();
        $startStr = $startOfMonth->format('Y-m-d');
        $endStr = $endOfMonth->format('Y-m-d');

        Holiday::where('created_by', $userId)
            ->where('start_date', '<=', $endStr)
            ->where('end_date', '>=', $startStr)
            ->delete();

        LeaveApplication::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->where('start_date', '<=', $endStr)
            ->where('end_date', '>=', $startStr)
            ->delete();

        Attendance::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$startStr, $endStr])
            ->delete();

        // Loans/overtimes are cleared by overlap-with-the-month, not just
        // boundary dates, since this seeder also creates a deliberately
        // multi-month loan/overtime to exercise the date-overlap payroll fix.
        Loan::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->where('start_date', '<=', $endStr)
            ->where('end_date', '>=', $startStr)
            ->delete();

        Overtime::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->where('start_date', '<=', $endStr)
            ->where('end_date', '>=', $startStr)
            ->delete();

        // Allowances/Deductions have no date range of their own (they're an
        // ongoing, perpetual entry per the Set Salary design) — this seeder
        // owns the full set for its target employees, so it clears and
        // regenerates all of them on every run rather than scoping by month.
        Allowance::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->delete();

        Deduction::where('created_by', $userId)
            ->whereIn('employee_id', $employeeIds)
            ->delete();
    }

    /**
     * Create one paid and one unpaid holiday in the month, both landing on a
     * working weekday so the unpaid one actually exercises the unpaid-holiday
     * payroll deduction.
     *
     * @return array<string> The created holiday dates (Y-m-d).
     */
    private function seedHolidays($userId, Carbon $startOfMonth, Carbon $endOfMonth): array
    {
        $holidayTypeId = HolidayType::where('created_by', $userId)->value('id');

        $paidDate = $this->nearestWeekday($startOfMonth->copy()->day(min(5, $endOfMonth->day)));
        $unpaidDate = $this->nearestWeekday($startOfMonth->copy()->day(min(20, $endOfMonth->day)));

        if ($unpaidDate->equalTo($paidDate)) {
            $unpaidDate->addDay();
        }

        $holidays = [
            [
                'name' => 'Company Annual Day',
                'start_date' => $paidDate->format('Y-m-d'),
                'end_date' => $paidDate->format('Y-m-d'),
                'description' => 'Paid company holiday to celebrate the annual company day. All employees receive full pay.',
                'is_paid' => true,
            ],
            [
                'name' => 'Office Maintenance Closure',
                'start_date' => $unpaidDate->format('Y-m-d'),
                'end_date' => $unpaidDate->format('Y-m-d'),
                'description' => 'Unpaid office closure for scheduled annual maintenance. Employees are not required to attend and one day will be deducted from salary.',
                'is_paid' => false,
            ],
        ];

        $createdDates = [];

        foreach ($holidays as $holiday) {
            Holiday::create(array_merge($holiday, [
                'holiday_type_id' => $holidayTypeId,
                'creator_id' => $userId,
                'created_by' => $userId,
            ]));

            $createdDates[] = $holiday['start_date'];
        }

        return $createdDates;
    }

    /**
     * Create leave applications per employee covering:
     *  - 1 paid full-day leave, status=approved
     *  - 1 unpaid full-day leave, status rotating approved/pending/rejected
     *    across employees so all 3 statuses are represented
     *  - All 4 half-day-leave combinations: {paid, unpaid} x {worked, no-show}
     *    for both the 'before' and 'after' break boundary, so every payroll
     *    half-day-leave branch is exercised on every employee regardless of
     *    how many employees exist.
     *
     * @return array<string> Set of "employeeId|Y-m-d" keys that must NOT get
     *                        an attendance row (the half-day-leave no-show cases).
     */
    private function seedLeaveApplications($userId, $employees, Carbon $startOfMonth, Carbon $endOfMonth, array $holidayDates): array
    {
        $leaveTypes = LeaveType::where('created_by', $userId)->get();
        $paidLeaveTypes = $leaveTypes->where('is_paid', true)->values();
        $unpaidLeaveTypes = $leaveTypes->where('is_paid', false)->values();

        if ($paidLeaveTypes->isEmpty() || $unpaidLeaveTypes->isEmpty()) {
            return [];
        }

        $statuses = ['approved', 'pending', 'rejected'];
        $noShowDates = [];

        // Per-employee day-offsets so each employee's leaves land on different
        // days. Spread across the month in 4 bands: week1(1-5), week2(7-11),
        // week3(13-17), week4(19-23). Each employee gets a unique shift within
        // each band so no two employees share the same leave date.
        $leaveReasons = [
            'paid_full'    => ['Annual leave for personal travel.', 'Planned family event.', 'Medical appointment.', 'Personal commitment.', 'Vacation leave.'],
            'unpaid_full'  => ['Attending a relative\'s wedding.', 'Personal emergency.', 'Extended family visit.', 'Unpaid personal leave requested.', 'Out-of-town family obligation.'],
            'paid_half_b'  => ['Morning doctor\'s appointment, returning after lunch.', 'Bank errand in the morning.', 'School event for child in the morning.', 'Dental appointment before noon.', 'Government office visit in the morning.'],
            'paid_half_a'  => ['Leaving early for a medical follow-up.', 'Early departure for travel connection.', 'Childcare pickup in the afternoon.', 'Afternoon physiotherapy session.', 'Early leave for family commitment.'],
            'unpaid_half_b'=> ['Morning personal errand, back after break.', 'Unpaid morning leave for court appearance.', 'Morning visa appointment.', 'Unpaid leave for morning utility work at home.', 'Morning vehicle service appointment.'],
            'unpaid_half_a'=> ['Unpaid afternoon leave for home inspection.', 'Leaving early for out-of-town travel.', 'Unpaid early departure for personal matter.', 'Afternoon unpaid leave for family obligation.', 'Early leave for property registration.'],
        ];

        foreach ($employees as $index => $employee) {
            if (!$employee->user_id) {
                continue;
            }

            // Shift each employee's base offset by 1 day so leaves never collide.
            $shift = $index % 5; // 0-4 day shift within each week-band

            $usedDates = $holidayDates;
            $paidType = $paidLeaveTypes[$index % $paidLeaveTypes->count()];
            $unpaidType = $unpaidLeaveTypes[$index % $unpaidLeaveTypes->count()];
            $unpaidStatus = $statuses[$index % count($statuses)];

            $r = fn(string $key) => $leaveReasons[$key][$index % 5];

            // --- 1. Paid full-day leave (week 1, Mon-ish) ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 1 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $paidType->id, $date, $date, 1, false, null, 'approved', $r('paid_full'));

            // --- 2. Unpaid full-day leave (week 2), status rotates ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 7 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $unpaidType->id, $date, $date, 1, false, null, $unpaidStatus, $r('unpaid_full'));

            // --- 3. Paid half-day leave before break, employee works afternoon (week 2, +2) ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 9 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $paidType->id, $date, $date, 0.5, true, 'before', 'approved', $r('paid_half_b'));

            // --- 4. Paid half-day leave after break, employee does NOT show up (week 3) ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 13 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $paidType->id, $date, $date, 0.5, true, 'after', 'approved', $r('paid_half_a'));
            $noShowDates[] = $employee->user_id . '|' . $date->format('Y-m-d');

            // --- 5. Unpaid half-day leave before break, employee works afternoon (week 3, +2) ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 15 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $unpaidType->id, $date, $date, 0.5, true, 'before', 'approved', $r('unpaid_half_b'));

            // --- 6. Unpaid half-day leave after break, employee does NOT show up (week 4) ---
            $date = $this->nextAvailableDate($startOfMonth, $endOfMonth, 19 + $shift, $usedDates);
            $usedDates[] = $date->format('Y-m-d');
            $this->createLeave($userId, $employee->user_id, $unpaidType->id, $date, $date, 0.5, true, 'after', 'approved', $r('unpaid_half_a'));
            $noShowDates[] = $employee->user_id . '|' . $date->format('Y-m-d');
        }

        return $noShowDates;
    }

    private function createLeave($userId, $employeeId, $leaveTypeId, Carbon $start, Carbon $end, $totalDays, bool $isHalfDay, ?string $halfDayType, string $status, string $reason): void
    {
        $leave = [
            'employee_id' => $employeeId,
            'leave_type_id' => $leaveTypeId,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'total_days' => $totalDays,
            'reason' => $reason,
            'status' => $status,
            'is_half_day' => $isHalfDay,
            'half_day_type' => $halfDayType,
            'creator_id' => $userId,
            'created_by' => $userId,
        ];

        if ($status !== 'pending') {
            $leave['approved_by'] = $userId;
            $leave['approved_at'] = $start->copy()->subDay()->format('Y-m-d H:i:s');
            $leave['approver_comment'] = $status === 'approved'
                ? 'Approved as per company policy.'
                : 'Rejected due to project deadlines.';
        }

        LeaveApplication::create($leave);
    }

    /**
     * Walk forward from startOfMonth + dayOffset until a weekday not already
     * used (by a holiday or another leave for this employee) is found.
     */
    private function nextAvailableDate(Carbon $startOfMonth, Carbon $endOfMonth, int $dayOffset, array $usedDates): Carbon
    {
        $date = $startOfMonth->copy()->addDays($dayOffset);
        if ($date->greaterThan($endOfMonth)) {
            $date = $startOfMonth->copy();
        }

        $guard = 0;
        while (
            in_array($date->dayOfWeek, [0, 6])
            || in_array($date->format('Y-m-d'), $usedDates)
        ) {
            $date->addDay();
            if ($date->greaterThan($endOfMonth)) {
                $date = $startOfMonth->copy();
            }
            if (++$guard > 60) {
                break; // safety valve, should never realistically hit this
            }
        }

        return $date;
    }

    /**
     * Create attendance records for each employee across the month's working
     * days, skipping holidays and full-day leave, only covering the working
     * half on a "worked" half-day-leave date, and skipping entirely on a
     * "no-show" half-day-leave date. Days after today are skipped since they
     * haven't happened yet. Each employee gets a different attendance
     * pattern (present/late/overtime/half-day/absent-by-omission).
     */
    private function seedAttendances($userId, $employees, Carbon $startOfMonth, Carbon $endOfMonth, array $holidayDates, array $noShowDates): void
    {
        $workingDaysIndices = json_decode(getCompanyAllSetting($userId)['working_days'] ?? '[]', true) ?: [1, 2, 3, 4, 5];
        $today = Carbon::now()->endOfDay();
        $lastDay = $endOfMonth->lessThan($today) ? $endOfMonth->copy() : $today->copy();

        foreach ($employees as $index => $employee) {
            if (!$employee->user_id) {
                continue;
            }

            $shift = $employee->shiftData;
            if (!$shift || !$shift->start_time || !$shift->end_time) {
                continue;
            }

            $approvedLeaves = LeaveApplication::where('employee_id', $employee->user_id)
                ->where('created_by', $userId)
                ->where('status', 'approved')
                ->get();

            for ($date = $startOfMonth->copy(); $date->lessThanOrEqualTo($lastDay); $date->addDay()) {
                $dateStr = $date->format('Y-m-d');

                if (!in_array($date->dayOfWeek, $workingDaysIndices)) {
                    continue;
                }
                if (in_array($dateStr, $holidayDates)) {
                    continue;
                }

                $leave = $approvedLeaves->first(function ($leave) use ($dateStr) {
                    return $dateStr >= $leave->start_date->format('Y-m-d')
                        && $dateStr <= $leave->end_date->format('Y-m-d');
                });

                if ($leave && !$leave->is_half_day) {
                    continue; // full day covered by leave — no attendance row
                }

                if ($leave && $leave->is_half_day) {
                    if (in_array($employee->user_id . '|' . $dateStr, $noShowDates)) {
                        continue; // deliberate no-show test case — no attendance row at all
                    }
                    [$clockIn, $clockOut] = $this->halfDayWorkWindow($shift, $leave->half_day_type);
                } else {
                    $pattern = ($index + $date->day) % 10;
                    if ($pattern <= 5) { // 60% present on time
                        $clockIn = $shift->start_time;
                        $clockOut = $shift->end_time;
                    } elseif ($pattern == 6) { // 10% late arrival
                        $clockIn = Carbon::parse($shift->start_time)->addMinutes(20 + $index)->format('H:i:s');
                        $clockOut = $shift->end_time;
                    } elseif ($pattern == 7) { // 10% overtime
                        $clockIn = $shift->start_time;
                        $clockOut = Carbon::parse($shift->end_time)->addHours(1)->addMinutes(15)->format('H:i:s');
                    } elseif ($pattern == 8) { // 10% severe shortfall, no leave (TEST CASE below)
                        // NOTE: an ordinary "half day" status (no leave involved)
                        // is effectively unreachable for a real shift under
                        // determineAttendanceStatus()'s rules — LATE/EARLY take
                        // priority over the hours-based half_day/absent fallback
                        // whenever the employee worked at least half the shift,
                        // and any clock-out before shift end always trips the
                        // EARLY flag. So a partial day always ends up as
                        // LATE/EARLY (still "present", no deduction) if they
                        // worked >= half, or ABSENT (full deduction) if they
                        // worked < half — never literally "half day" — unless
                        // it's driven by an approved half-day LEAVE (handled
                        // separately above) or there's no shift assigned at all.
                        // This case demonstrates the fixed behavior: clocking
                        // out at break start with no leave is a severe shortfall
                        // (well under half the shift) and must now correctly
                        // land on ABSENT instead of being waved through as
                        // EARLY/present with zero deduction.
                        $clockIn = $shift->start_time;
                        $clockOut = $shift->break_start_time ?? Carbon::parse($shift->start_time)->addHours(2)->format('H:i:s');
                    } else { // ~10% absent — no entry at all, demonstrates the absence deduction
                        continue;
                    }
                }

                $calculated = $this->attendanceService->calculateAttendanceData(
                    $clockIn,
                    $clockOut,
                    $shift,
                    $employee,
                    $date->copy(),
                    $employee->user_id
                );

                Attendance::updateOrCreate(
                    [
                        'employee_id' => $employee->user_id,
                        'date' => $dateStr,
                        'created_by' => $userId,
                    ],
                    [
                        'shift_id' => $shift->id,
                        'clock_in' => $clockIn,
                        'clock_out' => $clockOut,
                        'break_hour' => $calculated['total_hour']['total_break_hours'],
                        'total_hour' => $calculated['total_hour']['total_working_hours'],
                        'overtime_hours' => $calculated['overtime_hours'],
                        'overtime_amount' => $calculated['overtime_amount'],
                        'status' => self::STATUS_DB_MAP[$calculated['status']] ?? 'present',
                        'notes' => 'Monthly attendance record.',
                        'creator_id' => $userId,
                    ]
                );
            }
        }
    }

    /**
     * Work window for the half of the day a half-day-leave employee is
     * actually expected to clock in for. Uses the shift's break as the
     * boundary when configured, otherwise splits the shift evenly.
     */
    private function halfDayWorkWindow($shift, ?string $halfDayType): array
    {
        if ($shift->break_start_time && $shift->break_end_time) {
            return $halfDayType === 'before'
                ? [$shift->break_end_time, $shift->end_time]
                : [$shift->start_time, $shift->break_start_time];
        }

        $halfHours = max(1, $this->attendanceService->getWorkingHour($shift) / 2);
        $midpoint = Carbon::parse($shift->start_time)->addHours($halfHours)->format('H:i:s');

        return $halfDayType === 'before'
            ? [$midpoint, $shift->end_time]
            : [$shift->start_time, $midpoint];
    }

    /**
     * Create Set Salary data per employee covering:
     *  - 1 fixed + 1 percentage allowance
     *  - 1 fixed + 1 percentage deduction
     *  - 1 loan fully inside this month (simple case)
     *  - 1 loan spanning several months before/after this month (exercises
     *    the date-overlap fix — should still be deducted this month)
     *  - 1 active manual overtime spanning several months (same overlap fix)
     *  - 1 EXPIRED manual overtime overlapping this month (must NOT reach payroll)
     */
    private function seedSetSalaryData($userId, $employees, Carbon $startOfMonth, Carbon $endOfMonth): void
    {
        $allowanceTypeIds = AllowanceType::where('created_by', $userId)->pluck('id')->values();
        $deductionTypeIds = DeductionType::where('created_by', $userId)->pluck('id')->values();
        $loanTypeIds = LoanType::where('created_by', $userId)->pluck('id')->values();

        $fixedAllowanceAmounts = [500, 750, 1000, 1250];
        $percentageAllowanceAmounts = [5, 8, 10, 12];
        $fixedDeductionAmounts = [100, 200, 300, 400];
        $percentageDeductionAmounts = [2, 4, 6, 8];
        $fixedLoanAmounts = [1000, 2000, 5000, 7500];
        $percentageLoanAmounts = [2, 3, 5, 8];

        foreach ($employees as $index => $employee) {
            if (!$employee->user_id) {
                continue;
            }

            if ($allowanceTypeIds->isNotEmpty()) {
                Allowance::create([
                    'employee_id' => $employee->user_id,
                    'allowance_type_id' => $allowanceTypeIds[$index % $allowanceTypeIds->count()],
                    'type' => 'fixed',
                    'amount' => $fixedAllowanceAmounts[$index % count($fixedAllowanceAmounts)],
                    'creator_id' => $userId,
                    'created_by' => $userId,
                ]);

                if ($allowanceTypeIds->count() > 1) {
                    Allowance::create([
                        'employee_id' => $employee->user_id,
                        'allowance_type_id' => $allowanceTypeIds[($index + 1) % $allowanceTypeIds->count()],
                        'type' => 'percentage',
                        'amount' => $percentageAllowanceAmounts[$index % count($percentageAllowanceAmounts)],
                        'creator_id' => $userId,
                        'created_by' => $userId,
                    ]);
                }
            }

            if ($deductionTypeIds->isNotEmpty()) {
                Deduction::create([
                    'employee_id' => $employee->user_id,
                    'deduction_type_id' => $deductionTypeIds[$index % $deductionTypeIds->count()],
                    'type' => $index % 2 === 0 ? 'fixed' : 'percentage',
                    'amount' => $index % 2 === 0
                        ? $fixedDeductionAmounts[$index % count($fixedDeductionAmounts)]
                        : $percentageDeductionAmounts[$index % count($percentageDeductionAmounts)],
                    'creator_id' => $userId,
                    'created_by' => $userId,
                ]);
            }

            if ($loanTypeIds->isNotEmpty()) {
                $loanTitles = ['Home Renovation Loan', 'Vehicle Purchase Loan', 'Medical Emergency Loan', 'Education Assistance Loan'];
                $multiLoanTitles = ['Long-term Personal Loan', 'Housing Down Payment Loan', 'Family Medical Loan', 'Higher Education Loan'];

                Loan::create([
                    'title' => $loanTitles[$index % count($loanTitles)],
                    'employee_id' => $employee->user_id,
                    'loan_type_id' => $loanTypeIds[$index % $loanTypeIds->count()],
                    'type' => 'fixed',
                    'amount' => $fixedLoanAmounts[$index % count($fixedLoanAmounts)],
                    'start_date' => $startOfMonth->format('Y-m-d'),
                    'end_date' => $endOfMonth->format('Y-m-d'),
                    'reason' => 'Employee requested a short-term loan for personal expenses, approved by HR.',
                    'creator_id' => $userId,
                    'created_by' => $userId,
                ]);

                Loan::create([
                    'title' => $multiLoanTitles[$index % count($multiLoanTitles)],
                    'employee_id' => $employee->user_id,
                    'loan_type_id' => $loanTypeIds[($index + 1) % $loanTypeIds->count()],
                    'type' => 'percentage',
                    'amount' => $percentageLoanAmounts[$index % count($percentageLoanAmounts)],
                    'start_date' => $startOfMonth->copy()->subMonths(3)->format('Y-m-d'),
                    'end_date' => $endOfMonth->copy()->addMonths(3)->format('Y-m-d'),
                    'reason' => 'Multi-month loan approved by management, deducted in equal monthly instalments.',
                    'creator_id' => $userId,
                    'created_by' => $userId,
                ]);
            }

            $overtimeTitles = ['Project Deadline Support', 'Quarter-end Reporting', 'System Migration Assistance', 'Client Delivery Overtime', 'Product Launch Support'];

            Overtime::create([
                'title' => $overtimeTitles[$index % count($overtimeTitles)],
                'employee_id' => $employee->user_id,
                'total_days' => 10,
                'hours' => 5 + $index,
                'rate' => 100,
                'start_date' => $startOfMonth->copy()->subMonths(2)->format('Y-m-d'),
                'end_date' => $endOfMonth->copy()->addMonths(2)->format('Y-m-d'),
                'notes' => 'Approved overtime for extended project support across multiple months.',
                'status' => 'active',
                'creator_id' => $userId,
                'created_by' => $userId,
            ]);

            Overtime::create([
                'title' => 'Legacy Overtime Adjustment',
                'employee_id' => $employee->user_id,
                'total_days' => 5,
                'hours' => 8,
                'rate' => 100,
                'start_date' => $startOfMonth->format('Y-m-d'),
                'end_date' => $endOfMonth->format('Y-m-d'),
                'notes' => 'Previously approved overtime that has since expired and should not be included in current payroll.',
                'status' => 'expired',
                'creator_id' => $userId,
                'created_by' => $userId,
            ]);
        }
    }

    /**
     * Nudge a date forward onto the nearest Monday-Friday weekday.
     */
    private function nearestWeekday(Carbon $date): Carbon
    {
        while (in_array($date->dayOfWeek, [0, 6])) {
            $date->addDay();
        }

        return $date;
    }
}
