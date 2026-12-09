<?php

namespace Workdo\Timesheet\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Workdo\Timesheet\Models\Timesheet;
use Workdo\Timesheet\Http\Requests\StoreTimesheetRequest;
use Workdo\Timesheet\Http\Requests\UpdateTimesheetRequest;
use Workdo\Timesheet\Events\CreateTimesheet;
use Workdo\Timesheet\Events\UpdateTimesheet;
use Workdo\Timesheet\Events\DestroyTimesheet;
use App\Models\User;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Models\Holiday;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Taskly\Models\Project;
use Workdo\Taskly\Models\ProjectTask;

class TimesheetController extends Controller
{
    public function index()
    {
        if (Auth::user()->can('manage-timesheet')) {
            $query = Timesheet::with(['user:id,name,avatar'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-timesheet')) {
                        $q->where('timesheets.created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-timesheet')) {
                        $q->where('timesheets.user_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                });

            $targetDate = $this->targetMonth();
            $startOfMonth = $targetDate->copy()->startOfMonth()->toDateString();
            $endOfMonth = $targetDate->copy()->endOfMonth()->toDateString();
            // If viewing current month, limit end date to today
            $today = now();
            if ($targetDate->format('Y-m') === $today->format('Y-m')) {
                $endOfMonth = $today->toDateString();
            }

            $timesheets = $query->whereBetween('date', [$startOfMonth, $endOfMonth])
                ->orderBy('date', 'asc')
                ->get()
                ->map(function ($ts) {
                    $arr = $ts->toArray();
                    $arr['date'] = $ts->date ? $ts->date->toDateString() : null;
                    return $arr;
                });

            $timesheets = new \Illuminate\Pagination\LengthAwarePaginator(
                $timesheets,
                $timesheets->count(),
                max(1, $timesheets->count()),
                1,
                ['path' => request()->url(), 'query' => request()->query()]
            );

            // Add project and task names if modules are active
            if (module_is_active('Taskly')) {
                $timesheets->getCollection()->transform(function ($timesheet) {
                    try {
                        if (($timesheet['project_id'] ?? null) && class_exists('\Workdo\Taskly\Models\Project')) {
                            $project = Project::find($timesheet['project_id']);
                            $timesheet['project_name'] = $project ? $project->name : null;
                        }
                        if (($timesheet['task_id'] ?? null) && class_exists('\Workdo\Taskly\Models\ProjectTask')) {
                            $task = ProjectTask::find($timesheet['task_id']);
                            $timesheet['task_name'] = $task ? $task->title : null;
                        }
                    } catch (\Exception $e) {
                        // keep null
                    }
                    return $timesheet;
                });
            }

            $users = [];
            if (Auth::user()->can('manage-any-timesheet')) {
                $users = User::where('created_by', creatorId())
                    ->whereHas('roles', fn($q) => $q->where('name', 'staff'))
                    ->select('id', 'name')
                    ->get();
            }

            $projects = [];
            if (module_is_active('Taskly') && class_exists('\Workdo\Taskly\Models\Project')) {
                try {
                    if (Auth::user()->can('manage-any-timesheet')) {
                        $projects = Project::where('created_by', creatorId())
                            ->select('id', 'name')
                            ->get();
                    } else {
                        $projects = Project::whereHas('users', fn($q) => $q->where('user_id', Auth::id()))
                            ->select('id', 'name')
                            ->get();
                    }
                } catch (\Exception $e) {
                    $projects = [];
                }
            }

            return Inertia::render('Timesheet/Index', [
                'timesheets' => $timesheets,
                'hasHRM' => module_is_active('Hrm'),
                'hasTaskly' => module_is_active('Taskly'),
                'users' => $users,
                'projects' => $projects,
                'workingDays' => $this->getWorkingDays(),
                'employeeLeaves' => $this->getEmployeeLeaves(),
                'holidays' => $this->getHolidays(),
            ]);
        }
        return back()->with('error', __('Permission denied'));
    }

    public function store(StoreTimesheetRequest $request)
    {
        if (Auth::user()->can('create-timesheet')) {
            try {
                $validated = $request->validated();

                if (empty($validated['user_id'])) {
                    $validated['user_id'] = Auth::id();
                }

                if (module_is_active('Hrm')) {
                    $hrmError = $this->validateHrmRestrictions($validated['user_id'], $validated['date']);
                    if ($hrmError) {
                        return back()->with('error', $hrmError);
                    }
                }

                // Validate remaining hours for clock_in_out type
                if ($validated['type'] === 'clock_in_out' && module_is_active('Hrm')) {
                    $remainingHours = $this->getRemainingHours($validated['user_id'], $validated['date']);
                    $requestedMinutes = ($validated['hours'] * 60) + $validated['minutes'];
                    $availableMinutes = ($remainingHours['hours'] * 60) + $remainingHours['minutes'];

                    if ($requestedMinutes > $availableMinutes) {
                        return back()->with('error', __('Insufficient remaining hours. Available: :hours hours :minutes minutes', [
                            'hours' => $remainingHours['hours'],
                            'minutes' => $remainingHours['minutes']
                        ]));
                    }
                }

                $timesheet = new Timesheet();
                $timesheet->fill($validated);
                $timesheet->creator_id = Auth::id();
                $timesheet->created_by = creatorId();
                $timesheet->save();

                CreateTimesheet::dispatch($request, $timesheet);

                return back()->with('success', __('The timesheet has been created successfully.'));
            } catch (\Exception $e) {
                \Log::error('Error creating timesheet: ' . $e->getMessage());
                return back()->with('error', __('Failed to create timesheet. Please try again.'));
            }
        }
        return redirect()->route('timesheet.index')->with('error', __('Permission denied'));
    }

    public function update(UpdateTimesheetRequest $request, Timesheet $timesheet)
    {
        if (Auth::user()->can('edit-timesheet') && $this->canAccessTimesheet($timesheet)) {
            try {
                $validated = $request->validated();
                $userId = $validated['user_id'] ?? $timesheet->user_id;

                if (module_is_active('Hrm')) {
                    $hrmError = $this->validateHrmRestrictions($userId, $validated['date']);
                    if ($hrmError) {
                        return back()->with('error', $hrmError);
                    }
                }

                // Validate remaining hours for clock_in_out type
                if ($validated['type'] === 'clock_in_out' && module_is_active('Hrm')) {
                    $remainingHours = $this->getRemainingHours($userId, $validated['date'], $timesheet->id);
                    $requestedMinutes = ($validated['hours'] * 60) + $validated['minutes'];
                    $availableMinutes = ($remainingHours['hours'] * 60) + $remainingHours['minutes'];

                    if ($requestedMinutes > $availableMinutes) {
                        return back()->with('error', __('Insufficient remaining hours. Available: :hours hours :minutes minutes', [
                            'hours' => $remainingHours['hours'],
                            'minutes' => $remainingHours['minutes']
                        ]));
                    }
                }
                
                $timesheet->update($validated);

                UpdateTimesheet::dispatch($request, $timesheet);

                return back()->with('success', __('The timesheet details are updated successfully.'));
            } catch (\Exception $e) {
                \Log::error('Error updating timesheet: ' . $e->getMessage());
                return back()->with('error', __('Failed to update timesheet. Please try again.'));
            }
        }
        return redirect()->route('timesheet.index')->with('error', __('Permission denied'));
    }

    public function destroy(Timesheet $timesheet)
    {
        if (Auth::user()->can('delete-timesheet') && $this->canAccessTimesheet($timesheet)) {
            try {
                DestroyTimesheet::dispatch($timesheet);
                
                $timesheet->delete();
                return back()->with('success', __('The timesheet has been deleted.'));
            } catch (\Exception $e) {
                \Log::error('Error deleting timesheet: ' . $e->getMessage());
                return back()->with('error', __('Failed to delete timesheet. Please try again.'));
            }
        }
        return redirect()->route('timesheet.index')->with('error', __('Permission denied'));
    }

    private function targetMonth(): \Carbon\Carbon
    {
        $month = request('month');

        return is_string($month) && preg_match('/^\d{4}-\d{2}(-\d{2})?$/', $month) && strtotime($month)
            ? \Carbon\Carbon::parse($month)
            : now();
    }

    private function getHolidays(): array
    {
        if (!module_is_active('Hrm') || !class_exists('\Workdo\Hrm\Models\Holiday')) {
            return [];
        }

        $targetDate = $this->targetMonth();
        $startOfMonth = $targetDate->copy()->startOfMonth()->toDateString();
        $endOfMonth = $targetDate->copy()->endOfMonth()->toDateString();

        $holidays = Holiday::where('created_by', creatorId())
            ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                $q->whereBetween('start_date', [$startOfMonth, $endOfMonth])
                  ->orWhereBetween('end_date', [$startOfMonth, $endOfMonth])
                  ->orWhere(function ($q2) use ($startOfMonth, $endOfMonth) {
                      $q2->where('start_date', '<=', $startOfMonth)->where('end_date', '>=', $endOfMonth);
                  });
            })
            ->get();

        // day => holiday name
        $result = [];
        foreach ($holidays as $holiday) {
            $start = \Carbon\Carbon::parse($holiday->start_date);
            $end = \Carbon\Carbon::parse($holiday->end_date);
            $current = $start->copy();
            while ($current->lte($end)) {
                $dateStr = $current->toDateString();
                if ($dateStr >= $startOfMonth && $dateStr <= $endOfMonth) {
                    $result[$current->day] = $holiday->name;
                }
                $current->addDay();
            }
        }
        return $result;
    }

    private function getWorkingDays(): array
    {
        if (!module_is_active('Hrm')) {
            return [];
        }
        $globalSettings = getCompanyAllSetting();
        $workingDaysIndices = $globalSettings['working_days'] ?? '';
        $decoded = json_decode($workingDaysIndices, true);
        return is_array($decoded) ? array_map('intval', $decoded) : [];
    }

    private function getEmployeeLeaves(): array
    {
        if (!module_is_active('Hrm') || !class_exists('\Workdo\Hrm\Models\LeaveApplication')) {
            return [];
        }

        $targetDate = $this->targetMonth();
        $startOfMonth = $targetDate->copy()->startOfMonth()->toDateString();
        $endOfMonth = $targetDate->copy()->endOfMonth()->toDateString();

        $today = now()->toDateString();

        $leaves =LeaveApplication::with('leave_type:id,name')
            ->where('status', 'approved')
            ->where('created_by', creatorId())
            ->when(!Auth::user()->can('manage-any-timesheet'), fn($q) => $q->where('employee_id', Auth::id()))
            ->where('start_date', '<=', $today)
            ->where(function ($q) use ($startOfMonth, $endOfMonth) {
                $q->whereBetween('start_date', [$startOfMonth, $endOfMonth])
                  ->orWhereBetween('end_date', [$startOfMonth, $endOfMonth])
                  ->orWhere(function ($q2) use ($startOfMonth, $endOfMonth) {
                      $q2->where('start_date', '<=', $startOfMonth)->where('end_date', '>=', $endOfMonth);
                  });
            })
            ->get();

        $result = [];
        foreach ($leaves as $leave) {
            $userId = $leave->employee_id;
            $start = \Carbon\Carbon::parse($leave->start_date);
            $end = \Carbon\Carbon::parse($leave->end_date);
            $current = $start->copy();
            while ($current->lte($end)) {
                $dateStr = $current->toDateString();
                if ($dateStr >= $startOfMonth && $dateStr <= $endOfMonth) {
                    if (!isset($result[$userId])) $result[$userId] = [];
                    $result[$userId][$current->day] = $leave->leave_type->name ?? 'Leave';
                }
                $current->addDay();
            }
        }
        return $result;
    }

    private function validateHrmRestrictions(int $userId, string $date): ?string
    {
        $date = \Carbon\Carbon::parse($date);
        $dateStr = $date->toDateString();

        $settings = getCompanyAllSetting();
        $workingDaysArray = json_decode($settings['working_days'] ?? '[]', true) ?? [];
        if (!empty($workingDaysArray) && !in_array($date->dayOfWeek, $workingDaysArray)) {
            return __('Timesheet cannot be created for non-working days.');
        }

        $isHoliday = Holiday::where('created_by', creatorId())
            ->where('start_date', '<=', $dateStr)
            ->where('end_date', '>=', $dateStr)
            ->exists();
        if ($isHoliday) {
            return __('Timesheet cannot be created on holidays.');
        }

        $isOnLeave = LeaveApplication::where('created_by', creatorId())
            ->where('employee_id', $userId)
            ->where('status', 'approved')
            ->where('start_date', '<=', $dateStr)
            ->where('end_date', '>=', $dateStr)
            ->where(function ($q) {
                $q->where('is_half_day', false)->orWhereNull('is_half_day');
            })
            ->exists();
        if ($isOnLeave) {
            return __('Timesheet cannot be created while employee is on leave.');
        }

        return null;
    }

    private function canAccessTimesheet(Timesheet $timesheet)
    {
        if (Auth::user()->can('manage-any-timesheet')) {
            return $timesheet->created_by === creatorId();
        }
        return $timesheet->user_id === Auth::id();
    }

    public function getAttendanceHours($userId, $date)
    {
        if (!module_is_active('Hrm')) {
            return null;
        }

        $attendance = Attendance::where('employee_id', $userId)
            ->whereDate('date', $date)
            ->first();

        if (!$attendance || !$attendance->total_hour) {
            return null;
        }

        $totalHours = $attendance->total_hour;
        $hours = floor($totalHours);
        $minutes = ($totalHours - $hours) * 60;

        return [
            'hours' => $hours,
            'minutes' => round($minutes / 15) * 15 // Round to nearest 15 minutes
        ];
    }

    public function fetchAttendanceHours()
    {
        $userId = request('user_id');
        $date = request('date');
        $excludeId = request('exclude_id');

        if (!$userId || !$date || !strtotime((string) $date)) {
            return response()->json(['error' => __('User ID and date are required')], 400);
        }

        $allowed = Auth::user()->can('manage-timesheet') && ((int) $userId === Auth::id()
            || (Auth::user()->can('manage-any-timesheet') && User::where('id', $userId)->where('created_by', creatorId())->exists()));
        if (!$allowed) {
            return response()->json(['error' => __('Permission denied')], 403);
        }
        if ($excludeId && !Timesheet::where('id', $excludeId)->where('created_by', creatorId())->exists()) {
            $excludeId = null;
        }

        $attendance = $this->getAttendanceHours($userId, $date);
        $remainingHours = $this->getRemainingHours($userId, $date, $excludeId);
        
        return response()->json([
            'total_hours' => $attendance['hours'] ?? 0,
            'total_minutes' => $attendance['minutes'] ?? 0,
            'remaining_hours' => $remainingHours['hours'] ?? 0,
            'remaining_minutes' => $remainingHours['minutes'] ?? 0,
            'used_hours' => ($attendance['hours'] ?? 0) - ($remainingHours['hours'] ?? 0),
            'used_minutes' => ($attendance['minutes'] ?? 0) - ($remainingHours['minutes'] ?? 0)
        ]);
    }

    public function getRemainingHours($userId, $date, $excludeTimesheetId = null)
    {
        if (!module_is_active('Hrm')) {
            return ['hours' => 0, 'minutes' => 0];
        }

        $totalAttendance = $this->getAttendanceHours($userId, $date);
        if (!$totalAttendance) {
            return ['hours' => 0, 'minutes' => 0];
        }

        // Get existing timesheets for the day, excluding current one if editing
        $query = Timesheet::where('user_id', $userId)->whereDate('date', $date);
        if ($excludeTimesheetId) {
            $query->where('id', '!=', $excludeTimesheetId);
        }
        $existingTimesheets = $query->get();

        $usedHours = $existingTimesheets->sum('hours');
        $usedMinutes = $existingTimesheets->sum('minutes');

        // Convert to total minutes for calculation
        $totalMinutes = ($totalAttendance['hours'] * 60) + $totalAttendance['minutes'];
        $usedTotalMinutes = ($usedHours * 60) + $usedMinutes;
        $remainingMinutes = max(0, $totalMinutes - $usedTotalMinutes);

        return [
            'hours' => intval($remainingMinutes / 60),
            'minutes' => $remainingMinutes % 60
        ];
    }
}