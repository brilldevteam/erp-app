<?php

namespace Workdo\Hrm\Http\Controllers;

use App\Models\User;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Http\Requests\StoreAttendanceRequest;
use Workdo\Hrm\Http\Requests\UpdateAttendanceRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Events\CreateAttendance;
use Workdo\Hrm\Events\UpdateAttendance;
use Workdo\Hrm\Events\DestroyAttendance;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\IpRestrict;
use Workdo\Hrm\Services\AttendanceCalculationService;

class AttendanceController extends Controller
{
    private $calculationService;

    public function __construct(AttendanceCalculationService $calculationService)
    {
        $this->calculationService = $calculationService;
    }

    /**
     * Map calculated status to database enum values
     * Database enum only accepts: 'present', 'half day', 'absent'
     */
    private function mapStatusToDbEnum($calculatedStatus)
    {
        $statusMap = [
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

        return $statusMap[$calculatedStatus] ?? 'present';
    }

    public function index()
    {
        if (Auth::user()->can('manage-attendances')) {
            $currentMonth = request('month') ? \Carbon\Carbon::parse(request('month')) : now();
            $startOfMonth = $currentMonth->copy()->startOfMonth()->toDateString();
            $endOfMonth = $currentMonth->copy()->endOfMonth()->toDateString();

            $attendances = Attendance::query()
                ->with(['user', 'shift'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-attendances')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-attendances')) {
                        $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->whereBetween('date', [$startOfMonth, $endOfMonth])
                ->orderBy('date', 'asc')
                ->get()
                ->map(function($attendance) {
                    $halfDayType = $this->calculationService->getHalfDayLeaveType(
                        $attendance->date,
                        $attendance->employee_id
                    );

                    $lateEarlyFlags = $this->calculationService->calculateLateEarlyFlags(
                        $attendance->clock_in,
                        $attendance->clock_out,
                        $attendance->shift,
                        $halfDayType
                    );

                    $currentStatus = $this->calculationService->determineAttendanceStatus(
                        $attendance->date,
                        $attendance->employee_id,
                        $attendance->clock_in,
                        $attendance->clock_out,
                        $attendance->shift,
                        $attendance->total_hour
                    );

                    return [
                        'id' => $attendance->id,
                        'employee_id' => $attendance->employee_id,
                        'shift_id' => $attendance->shift_id,
                        'date' => $attendance->date ? $attendance->date->format('Y-m-d') : null,
                        'clock_in' => $attendance->clock_in,
                        'clock_out' => $attendance->clock_out,
                        'total_hour' => $attendance->total_hour,
                        'break_hour' => $attendance->break_hour,
                        'overtime_hours' => $attendance->overtime_hours,
                        'overtime_amount' => $attendance->overtime_amount,
                        'status' => $currentStatus,
                        'notes' => $attendance->notes,
                        'is_late' => $lateEarlyFlags['is_late'],
                        'is_early' => $lateEarlyFlags['is_early'],
                        'is_pending' => $attendance->clock_in && !$attendance->clock_out,
                        'user' => $attendance->user,
                        'shift' => $attendance->shift,
                    ];
                });

            $leaves = LeaveApplication::where('created_by', creatorId())
                ->where('status', 'approved')
                ->where(function($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereBetween('start_date', [$startOfMonth, $endOfMonth])
                      ->orWhereBetween('end_date', [$startOfMonth, $endOfMonth])
                      ->orWhere(function($q2) use ($startOfMonth, $endOfMonth) {
                          $q2->where('start_date', '<=', $startOfMonth)
                             ->where('end_date', '>=', $endOfMonth);
                      });
                })
                ->with(['employee', 'leave_type'])
                ->get()
                ->map(function($leave) {
                    return [
                        'id' => $leave->id,
                        'employee_id' => $leave->employee_id,
                        'start_date' => $leave->start_date->format('Y-m-d'),
                        'end_date' => $leave->end_date->format('Y-m-d'),
                        'total_days' => $leave->total_days,
                        'reason' => $leave->reason,
                        'status' => $leave->status,
                        'leave_type' => $leave->leave_type,
                        'is_half_day' => $leave->is_half_day,
                        'half_day_type' => $leave->half_day_type,
                    ];
                });

            $holidays = Holiday::where('created_by', creatorId())
                ->where(function($q) use ($startOfMonth, $endOfMonth) {
                    $q->whereBetween('start_date', [$startOfMonth, $endOfMonth])
                      ->orWhereBetween('end_date', [$startOfMonth, $endOfMonth])
                      ->orWhere(function($q2) use ($startOfMonth, $endOfMonth) {
                          $q2->where('start_date', '<=', $startOfMonth)
                             ->where('end_date', '>=', $endOfMonth);
                      });
                })
                ->get()
                ->map(function($holiday) {
                    return [
                        'id' => $holiday->id,
                        'name' => $holiday->name,
                        'start_date' => $holiday->start_date->format('Y-m-d'),
                        'end_date' => $holiday->end_date->format('Y-m-d'),
                        'description' => $holiday->description,
                        'is_paid' => $holiday->is_paid,
                    ];
                });

            return Inertia::render('Hrm/Attendances/Index', [
                'attendances' => ['data' => $attendances],
                'leaves' => $leaves,
                'holidays' => $holidays,
                'employees' => $this->getFilteredEmployees(),
                'workingDays' => json_decode(getCompanyAllSetting(creatorId())['working_days'] ?? '[]', true),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreAttendanceRequest $request)
    {
        if (Auth::user()->can('create-attendances')) {
            $validated = $request->validated();
            $validated['employee_id'] = (int)$validated['employee_id'];

            $exists = Attendance::where('employee_id', $validated['employee_id'])
                ->where('date', $validated['date'])
                ->where('created_by', creatorId())
                ->exists();
            if ($exists) {
                return redirect()->back()->with('error', __('Attendance record already exists for this employee and date.'));
            }

            $date = \Carbon\Carbon::parse($validated['date']);
            $settings = getCompanyAllSetting(creatorId());
            $workingDaysArray = json_decode($settings['working_days'] ?? '[]', true) ?? [];
            $isWorkingDay = in_array($date->dayOfWeek, $workingDaysArray);

            if (!$isWorkingDay) {
                return redirect()->back()->with('error', __('Attendance cannot be created for non-working days.'));
            }

            $isOnLeave = LeaveApplication::where('created_by', creatorId())
                ->where('employee_id', $validated['employee_id'])
                ->where('status', 'approved')
                ->where('start_date', '<=', $date->toDateString())
                ->where('end_date', '>=', $date->toDateString())
                ->where(function($q) {
                    $q->where('is_half_day', false)->orWhereNull('is_half_day');
                })
                ->exists();

            if ($isOnLeave) {
                return redirect()->back()->with('error', __('Employee is on leave for this date.'));
            }

            $isHoliday = Holiday::where('created_by', creatorId())
                ->where('start_date', '<=', $date->toDateString())
                ->where('end_date', '>=', $date->toDateString())
                ->exists();

            if ($isHoliday) {
                return redirect()->back()->with('error', __('Attendance cannot be created on holidays.'));
            }

            $employee = Employee::with('shiftData')->where('user_id', $validated['employee_id'])->where('created_by', creatorId())->first();
            $shift = $employee ? $employee->shiftData : null;

            $calculatedData = $this->calculationService->calculateAttendanceData(
                $validated['clock_in'],
                $validated['clock_out'],
                $shift,
                $employee,
                $validated['date'],
                $validated['employee_id']
            );

            $attendance = new Attendance();
            $attendance->employee_id = $validated['employee_id'];
            $attendance->shift_id = is_object($shift) ? $shift->id : $shift;
            $attendance->date = $validated['date'];
            $attendance->clock_in = $validated['clock_in'];
            $attendance->clock_out = $validated['clock_out'];
            $attendance->total_hour = $calculatedData['total_hour']['total_working_hours'];
            $attendance->break_hour = $calculatedData['total_hour']['total_break_hours'];
            $attendance->overtime_hours = $calculatedData['overtime_hours'];
            $attendance->overtime_amount = $calculatedData['overtime_amount'];
            $attendance->status = $this->mapStatusToDbEnum($calculatedData['status']);
            $attendance->notes = $validated['notes'] ?? '';
            $attendance->creator_id = Auth::id();
            $attendance->created_by = creatorId();

            $attendance->save();

            CreateAttendance::dispatch($request, $attendance);

            return redirect()->route('hrm.attendances.index')->with('success', __('The attendance has been created successfully.'));
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateAttendanceRequest $request, Attendance $attendance)
    {
        if (Auth::user()->can('edit-attendances')) {
            $validated = $request->validated();

            if ($attendance->employee_id != $validated['employee_id'] || $attendance->date != $validated['date']) {
                $exists = Attendance::where('employee_id', $validated['employee_id'])
                    ->where('date', $validated['date'])
                    ->where('id', '!=', $attendance->id)
                    ->where('created_by', creatorId())
                    ->exists();

                if ($exists) {
                    return redirect()->back()->with('error', __('Attendance record already exists for this employee and date.'));
                }
            }

            $date = \Carbon\Carbon::parse($validated['date']);
            $settings = getCompanyAllSetting(creatorId());
            $workingDaysArray = json_decode($settings['working_days'] ?? '[]', true) ?? [];
            $isWorkingDay = in_array($date->dayOfWeek, $workingDaysArray);

            if (!$isWorkingDay) {
                return redirect()->back()->with('error', __('Attendance cannot be created for non-working days.'));
            }

            $isOnLeave = LeaveApplication::where('created_by', creatorId())
                ->where('employee_id', $validated['employee_id'])
                ->where('status', 'approved')
                ->where('start_date', '<=', $date->toDateString())
                ->where('end_date', '>=', $date->toDateString())
                ->where(function($q) {
                    $q->where('is_half_day', false)->orWhereNull('is_half_day');
                })
                ->exists();

            if ($isOnLeave) {
                return redirect()->back()->with('error', __('Employee is on leave for this date.'));
            }

            $isHoliday = Holiday::where('created_by', creatorId())
                ->where('start_date', '<=', $date->toDateString())
                ->where('end_date', '>=', $date->toDateString())
                ->exists();

            if ($isHoliday) {
                return redirect()->back()->with('error', __('Attendance cannot be created on holidays.'));
            }

            $employee = Employee::with('shiftData')->where('user_id', $validated['employee_id'])->where('created_by', creatorId())->first();
            $shift = $employee ? $employee->shiftData : null;

            $calculatedData = $this->calculationService->calculateAttendanceData(
                $validated['clock_in'],
                $validated['clock_out'],
                $shift,
                $employee,
                $validated['date'],
                $validated['employee_id']
            );

            $attendance->update([
                'employee_id' => $validated['employee_id'],
                'shift_id' => is_object($shift) ? $shift->id : $shift,
                'date' => $validated['date'],
                'clock_in' => $validated['clock_in'],
                'clock_out' => $validated['clock_out'],
                'total_hour' => $calculatedData['total_hour']['total_working_hours'],
                'break_hour' => $calculatedData['total_hour']['total_break_hours'],
                'overtime_hours' => $calculatedData['overtime_hours'],
                'overtime_amount' => $calculatedData['overtime_amount'],
                'status' => $this->mapStatusToDbEnum($calculatedData['status']),
                'notes' => $validated['notes'],
            ]);

            UpdateAttendance::dispatch($request, $attendance);

            return redirect()->back()->with('success', __('The attendance details are updated successfully.'));
        } else {
            return redirect()->route('hrm.attendances.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Attendance $attendance)
    {
        if (Auth::user()->can('delete-attendances')) {
            DestroyAttendance::dispatch($attendance);
            $attendance->delete();

            return redirect()->back()->with('success', __('The attendance has been deleted.'));
        } else {
            return redirect()->route('hrm.attendances.index')->with('error', __('Permission denied'));
        }
    }

    public function clockIn()
    {
        if (Auth::user()->can('clock-in')) {
            $employeeId = Auth::id();

            $employee = Employee::where('user_id', $employeeId)->where('created_by', creatorId())->first();
            if (!$employee) {
                return redirect()->back()->with('error', __('Please convert staff to employee first.'));
            }

            $setting = getCompanyAllSetting();
            if (isset($setting['ip_restrict']) && $setting['ip_restrict'] === 'on') {
                $userIp = request()->ip();
                $allowedIp = IpRestrict::where('ip', $userIp)
                    ->where('created_by', creatorId())
                    ->exists();

                if (!$allowedIp) {
                    return redirect()->back()->with('error', __('This IP is not allowed to clock in & clock out.'));
                }
            }

            // Auto clock-out logic: Check if employee didn't clock out yesterday
            $yesterday = now()->subDay()->toDateString();
            $yesterdayAttendance = Attendance::where('employee_id', $employeeId)
                ->where('date', $yesterday)
                ->where('created_by', creatorId())
                ->first();

            if ($yesterdayAttendance && $yesterdayAttendance->clock_in && !$yesterdayAttendance->clock_out) {
                $shift = $employee->shiftData;
                $shiftEndTime = $shift ? $this->calculationService->parseTime($shift->end_time) : now()->copy()->setTime(17, 0);

                $calculatedData = $this->calculationService->calculateAttendanceData(
                    $yesterdayAttendance->clock_in,
                    $shiftEndTime->format('H:i:s'),
                    $shift,
                    $employee,
                    $yesterdayAttendance->date,
                    $employeeId
                );

                $yesterdayAttendance->update([
                    'clock_out' => $shiftEndTime->format('H:i:s'),
                    'total_hour' => $calculatedData['total_hour']['total_working_hours'],
                    'break_hour' => $calculatedData['total_hour']['total_break_hours'],
                    'overtime_hours' => $calculatedData['overtime_hours'],
                    'overtime_amount' => $calculatedData['overtime_amount'],
                    'status' => $this->mapStatusToDbEnum($calculatedData['status']),
                ]);
            }

            $today = now()->toDateString();
            $existingAttendance = Attendance::where('employee_id', $employeeId)
                ->where('date', $today)
                ->where('created_by', creatorId())
                ->first();

            if ($existingAttendance && $existingAttendance->clock_in) {
                return redirect()->back()->with('error', __('You have already clocked in today.'));
            }

            $clockInTime = now()->format('H:i:s');
            $shift = $employee->shiftData ?? null;

            $halfDayLeaveError = $this->calculationService->validateClockInAgainstHalfDayLeave(
                $today,
                $employeeId,
                $clockInTime,
                $shift
            );

            if ($halfDayLeaveError) {
                return redirect()->back()->with('error', $halfDayLeaveError);
            }

            if ($existingAttendance) {
                $existingAttendance->update(['clock_in' => $clockInTime]);
            } else {
                Attendance::create([
                    'employee_id' => $employeeId,
                    'shift_id' => is_object($shift) ? $shift->id : $shift,
                    'date' => $today,
                    'clock_in' => $clockInTime,
                    'creator_id' => Auth::id(),
                    'created_by' => creatorId(),
                ]);
            }

            return redirect()->back()->with('success', __('Clocked in successfully.'));
        }

        return redirect()->back()->with('error', __('Permission denied'));
    }

    public function clockOut()
    {
        if (Auth::user()->can('clock-out')) {
            $setting = getCompanyAllSetting();
            if (isset($setting['ip_restrict']) && $setting['ip_restrict'] === 'on') {
                $userIp = request()->ip();
                $allowedIp = IpRestrict::where('ip', $userIp)
                    ->where('created_by', creatorId())
                    ->exists();

                if (!$allowedIp) {
                    return redirect()->back()->with('error', __('This IP is not allowed to clock in & clock out.'));
                }
            }

            $today = now()->toDateString();
            $employeeId = Auth::id();

            $attendance = Attendance::where('employee_id', $employeeId)
                ->where('date', $today)
                ->where('created_by', creatorId())
                ->first();

            if (!$attendance || !$attendance->clock_in) {
                return redirect()->back()->with('error', __('You must clock in first.'));
            }

            if ($attendance->clock_out) {
                return redirect()->back()->with('error', __('You have already clocked out today.'));
            }

            $clockOutTime = now()->format('H:i:s');
            $employee = Employee::with('shiftData')->where('user_id', $employeeId)->where('created_by', creatorId())->first();
            $shift = $employee ? $employee->shiftData : null;

            $calculatedData = $this->calculationService->calculateAttendanceData(
                $attendance->clock_in,
                $clockOutTime,
                $shift,
                $employee,
                $attendance->date,
                $employeeId
            );

            $attendance->update([
                'clock_out' => $clockOutTime,
                'total_hour' => $calculatedData['total_hour']['total_working_hours'],
                'break_hour' => $calculatedData['total_hour']['total_break_hours'],
                'overtime_hours' => $calculatedData['overtime_hours'],
                'overtime_amount' => $calculatedData['overtime_amount'],
                'status' => $this->mapStatusToDbEnum($calculatedData['status']),
            ]);

            return redirect()->back()->with('success', __('Clocked out successfully.'));
        }

        return redirect()->back()->with('error', __('Permission denied'));
    }

    public function getClockStatus()
    {
        $today = now()->toDateString();
        $employeeId = Auth::id();

        $attendance = Attendance::where('employee_id', $employeeId)
            ->where('date', $today)
            ->where('created_by', creatorId())
            ->first();

        return response()->json([
            'is_clocked_in' => $attendance && $attendance->clock_in && !$attendance->clock_out,
            'clock_in_time' => $attendance ? $attendance->clock_in : null,
            'clock_out_time' => $attendance ? $attendance->clock_out : null,
            'total_working_hours' => $attendance && $attendance->total_hour ? $attendance->total_hour . ' hours' : null,
        ]);
    }

    private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-attendances') && !Auth::user()->can('manage-any-attendances')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        $userIds = $employeeQuery->pluck('user_id');

        $users = User::emp()->where('created_by', creatorId())
            ->whereIn('id', $userIds)
            ->select('id', 'name', 'avatar')
            ->get()
            ->keyBy('id');

        $employees = Employee::where('created_by', creatorId())
            ->whereIn('user_id', $userIds)
            ->with('designation')
            ->get()
            ->keyBy('user_id');

        return $users->map(function ($user, $userId) use ($employees) {
            $employee = $employees->get($userId);
            return [
                'id' => $userId,
                'employee_record_id' => $employee?->id,
                'name' => $user->name,
                'avatar' => $user->avatar,
                'designation' => $employee?->designation ? [
                    'id' => $employee->designation->id,
                    'designation_name' => $employee->designation->designation_name,
                ] : null,
            ];
        })->values();
    }
}
