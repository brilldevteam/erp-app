<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Http\Requests\StoreLeaveApplicationRequest;
use Workdo\Hrm\Http\Requests\UpdateLeaveApplicationRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\User;
use Workdo\Hrm\Models\LeaveType;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Events\CreateLeaveApplication;
use Workdo\Hrm\Events\UpdateLeaveApplication;
use Workdo\Hrm\Events\DestroyLeaveApplication;
use Workdo\Hrm\Events\UpdateLeaveStatus;
use Workdo\Hrm\Models\Holiday;
use App\Models\EmailTemplate;

class LeaveApplicationController extends Controller
{
    public function index(Request $request)
    {
        if (Auth::user()->can('manage-leave-applications')) {
            $leaveapplications = LeaveApplication::query()
                ->with(['employee', 'leave_type', 'approved_by'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-leave-applications')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-leave-applications')) {
                        $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('reason'), function ($q) {
                    $q->where(function ($query) {
                        $query
                            ->where('reason', 'like', '%' . request('reason') . '%')
                            ->orWhereHas('employee', function ($subQuery) {
                                $subQuery->where('name', 'like', '%' . request('reason') . '%');
                            })
                            ->orWhereHas('leave_type', function ($subQuery) {
                                $subQuery->where('name', 'like', '%' . request('reason') . '%');
                            });
                    });
                })
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('employee_id'), fn($q) => $q->where('employee_id', request('employee_id')))
                ->when(request('leave_type_id'), fn($q) => $q->where('leave_type_id', request('leave_type_id')))
                ->when(request('date_from'), fn($q) => $q->whereDate('start_date', '>=', request('date_from')))
                ->when(request('date_to'), fn($q) => $q->whereDate('end_date', '<=', request('date_to')))
                ->when(request('is_paid'), function ($q) {
                    $isPaid = request('is_paid') === 'paid' ? true : false;
                    $q->whereHas('leave_type', function ($query) use ($isPaid) {
                        $query->where('is_paid', $isPaid);
                    });
                })
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $leaveScope = LeaveApplication::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-leave-applications')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-leave-applications')) {
                    $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $today = now()->toDateString();
            $summary = [
                'total' => (clone $leaveScope)->count(),
                'pending' => (clone $leaveScope)->where('status', 'pending')->count(),
                'on_leave_today' => (clone $leaveScope)->where('status', 'approved')->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->distinct()->count('employee_id'),
                'approved_days_this_year' => (int) (clone $leaveScope)->where('status', 'approved')->whereYear('start_date', now()->year)->sum('total_days'),
            ];

            return Inertia::render('Hrm/LeaveApplications/Index', [
                'leaveapplications' => $leaveapplications,
                'summary' => $summary,
                'employees' => $this->getFilteredEmployees(),
                'leavetypes' => LeaveType::where('created_by', creatorId())->select('id', 'name')->get(),
                'filters' => $request->only(['reason', 'status', 'employee_id', 'is_paid'])
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StoreLeaveApplicationRequest $request)
    {
        if (Auth::user()->can('create-leave-applications')) {
            $validated = $request->validated();

            if ($validated['is_half_day'] ?? false) {
                $validated['end_date'] = $validated['start_date'];
            }

            // Calculate total days
            $startDate = new \DateTime($validated['start_date']);
            $endDate = new \DateTime($validated['end_date']);
            $calendarDays = $startDate->diff($endDate)->days + 1;
            
            $totalDays = $validated['is_half_day'] ?? false ? 0.5 : $calendarDays;

            // Get leave type details
            $leaveType = LeaveType::where('created_by', creatorId())->find($validated['leave_type_id']);
            if (!$leaveType) {
                return redirect()
                    ->back()
                    ->withErrors(['leave_type_id' => __('Invalid leave type selected.')]);
            }
            // Validate working day, leave, and holiday
            // Get working days configuration
            $workingDays = getCompanyAllSetting(creatorId())['working_days'] ?? '';
            $workingDaysArray = json_decode($workingDays, true) ?? [];
            
            $leaveStartDate = \Carbon\Carbon::parse($validated['start_date']);
            $leaveEndDate = \Carbon\Carbon::parse($validated['end_date']);
            
            // Calculate total working days (excluding non-working days and holidays)
            $totalDays = 0;
            $currentCheckDate = $leaveStartDate->copy();
            $nonWorkingDates = [];
            $holidayDates = [];
            
            while ($currentCheckDate <= $leaveEndDate) {
                $dayOfWeek = $currentCheckDate->dayOfWeek;
                $dateString = $currentCheckDate->format('Y-m-d');
                
                // Check if this day is a working day
                $isWorkingDay = in_array($dayOfWeek, $workingDaysArray);
                
                if (!$isWorkingDay) {
                    $nonWorkingDates[] = $currentCheckDate->format('l, M d');
                    $currentCheckDate->addDay();
                    continue;
                }
                
                // Check if this day is a holiday
                $isHoliday = Holiday::where('created_by', creatorId())
                    ->where('start_date', '<=', $dateString)
                    ->where('end_date', '>=', $dateString)
                    ->exists();
                
                if ($isHoliday) {
                    $holidayDates[] = $currentCheckDate->format('l, M d');
                    $currentCheckDate->addDay();
                    continue;
                }
                
                // This is a working day, count it
                $totalDays++;
                $currentCheckDate->addDay();
            }
            
            // If no working days found, return error
            if ($totalDays === 0) {
                $errorMsg = __('The selected date range contains no working days.');
                if (!empty($nonWorkingDates)) {
                    $errorMsg .= ' ' . __('Non-working days: :days', ['days' => implode(', ', $nonWorkingDates)]);
                }
                if (!empty($holidayDates)) {
                    $errorMsg .= ' ' . __('Holidays: :days', ['days' => implode(', ', $holidayDates)]);
                }
                
                return redirect()
                    ->back()
                    ->withErrors(['start_date' => $errorMsg]);
            }
            // Get current year
            $currentYear = date('Y');

            // Calculate used leaves for this employee, leave type and current year
            $usedLeaves = LeaveApplication::where('employee_id', $validated['employee_id'])
                ->where('leave_type_id', $validated['leave_type_id'])
                ->whereIn('status', ['approved', 'pending'])
                ->whereYear('start_date', $currentYear)
                ->sum('total_days');

            // Check for overlapping leave applications
            $overlappingLeave = LeaveApplication::where('employee_id', $validated['employee_id'])
                ->where(function ($query) use ($validated) {
                    $query
                        ->whereBetween('start_date', [$validated['start_date'], $validated['end_date']])
                        ->orWhereBetween('end_date', [$validated['start_date'], $validated['end_date']])
                        ->orWhere(function ($q) use ($validated) {
                            $q->where('start_date', '<=', $validated['start_date'])->where('end_date', '>=', $validated['end_date']);
                        });
                })
                ->whereIn('status', ['approved', 'pending'])
                ->first();

            if ($overlappingLeave) {
                $startDate = \Carbon\Carbon::parse($overlappingLeave->start_date)->format('Y-m-d');
                $endDate = \Carbon\Carbon::parse($overlappingLeave->end_date)->format('Y-m-d');

                return redirect()
                    ->back()
                    ->withErrors([
                        'start_date' => "Leave already applied for overlapping dates from {$startDate} to {$endDate}",
                    ]);
            }

            // Check if requested days exceed available balance
            $availableLeaves = $leaveType->max_days_per_year - $usedLeaves;
            if ($totalDays > $availableLeaves) {
                return redirect()
                    ->back()
                    ->withErrors([
                        'start_date' => __('Insufficient leave balance. Available: :available days, Requested: :requested days', [
                            'available' => $availableLeaves,
                            'requested' => $totalDays,
                        ]),
                    ]);
            }

            $leaveapplication = new LeaveApplication();
            $leaveapplication->employee_id = (int) $validated['employee_id'];
            $leaveapplication->leave_type_id = (int) $validated['leave_type_id'];
            $leaveapplication->start_date = $validated['start_date'];
            $leaveapplication->end_date = $validated['end_date'];
            $leaveapplication->total_days = $totalDays;
            $leaveapplication->reason = $validated['reason'];
            $leaveapplication->is_half_day = $validated['is_half_day'] ?? false;
            $leaveapplication->half_day_type = $validated['half_day_type'] ?? null;
            
            if ($request->hasFile('document_file')) {
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'leave_applications');
                if($upload['flag'] == 1)
                {
                    $leaveapplication->attachment = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $leaveapplication->creator_id = Auth::id();
            $leaveapplication->created_by = creatorId();
            $leaveapplication->save();

            CreateLeaveApplication::dispatch($request, $leaveapplication);

            return redirect()->back()->with('success', __('The leave application has been created successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateLeaveApplicationRequest $request, LeaveApplication $leaveapplication)
    {
        if (Auth::user()->can('edit-leave-applications')) {
            $validated = $request->validated();

            if ($validated['is_half_day'] ?? false) {
                $validated['end_date'] = $validated['start_date'];
            }

            // Calculate total days
            $startDate = new \DateTime($validated['start_date']);
            $endDate = new \DateTime($validated['end_date']);
            $calendarDays = $startDate->diff($endDate)->days + 1;
            
            $totalDays = $validated['is_half_day'] ?? false ? 0.5 : $calendarDays;

            // Get leave type details
            $leaveType = LeaveType::where('created_by', creatorId())->find($validated['leave_type_id']);
            if (!$leaveType) {
                return redirect()
                    ->back()
                    ->withErrors(['leave_type_id' => __('Invalid leave type selected.')]);
            }
            // Get working days configuration
            $workingDays = getCompanyAllSetting(creatorId())['working_days'] ?? '';
            $workingDaysArray = json_decode($workingDays, true) ?? [];
            
            $leaveStartDate = \Carbon\Carbon::parse($validated['start_date']);
            $leaveEndDate = \Carbon\Carbon::parse($validated['end_date']);
            
            // Calculate total working days (excluding non-working days and holidays)
            $totalDays = 0;
            $currentCheckDate = $leaveStartDate->copy();
            $nonWorkingDates = [];
            $holidayDates = [];
            
            while ($currentCheckDate <= $leaveEndDate) {
                $dayOfWeek = $currentCheckDate->dayOfWeek;
                $dateString = $currentCheckDate->format('Y-m-d');
                
                // Check if this day is a working day
                $isWorkingDay = in_array($dayOfWeek, $workingDaysArray);
                
                if (!$isWorkingDay) {
                    $nonWorkingDates[] = $currentCheckDate->format('l, M d');
                    $currentCheckDate->addDay();
                    continue;
                }
                
                // Check if this day is a holiday
                $isHoliday = Holiday::where('created_by', creatorId())
                    ->where('start_date', '<=', $dateString)
                    ->where('end_date', '>=', $dateString)
                    ->exists();
                
                if ($isHoliday) {
                    $holidayDates[] = $currentCheckDate->format('l, M d');
                    $currentCheckDate->addDay();
                    continue;
                }
                
                // This is a working day, count it
                $totalDays++;
                $currentCheckDate->addDay();
            }
            
            // If no working days found, return error
            if ($totalDays === 0) {
                $errorMsg = __('The selected date range contains no working days.');
                if (!empty($nonWorkingDates)) {
                    $errorMsg .= ' ' . __('Non-working days: :days', ['days' => implode(', ', $nonWorkingDates)]);
                }
                if (!empty($holidayDates)) {
                    $errorMsg .= ' ' . __('Holidays: :days', ['days' => implode(', ', $holidayDates)]);
                }
                
                return redirect()
                    ->back()
                    ->withErrors(['start_date' => $errorMsg]);
            }
            // Get current year
            $currentYear = date('Y');

            // Calculate used leaves for this employee, leave type and current year (excluding current application)
            $usedLeaves = LeaveApplication::where('employee_id', $validated['employee_id'])
                ->where('leave_type_id', $validated['leave_type_id'])
                ->whereIn('status', ['approved', 'pending'])
                ->whereYear('start_date', $currentYear)
                ->where('id', '!=', $leaveapplication->id)
                ->sum('total_days');

            // Check for overlapping leave applications (excluding current application)
            $overlappingLeave = LeaveApplication::where('employee_id', $validated['employee_id'])
                ->where('id', '!=', $leaveapplication->id)
                ->where(function ($query) use ($validated) {
                    $query
                        ->whereBetween('start_date', [$validated['start_date'], $validated['end_date']])
                        ->orWhereBetween('end_date', [$validated['start_date'], $validated['end_date']])
                        ->orWhere(function ($q) use ($validated) {
                            $q->where('start_date', '<=', $validated['start_date'])->where('end_date', '>=', $validated['end_date']);
                        });
                })
                ->whereIn('status', ['approved', 'pending'])
                ->first();

            if ($overlappingLeave) {
                $startDate = \Carbon\Carbon::parse($overlappingLeave->start_date)->format('Y-m-d');
                $endDate = \Carbon\Carbon::parse($overlappingLeave->end_date)->format('Y-m-d');

                return redirect()
                    ->back()
                    ->withErrors([
                        'start_date' => __('Leave already applied for overlapping dates from :startDate to :endDate', [
                            'startDate' => $startDate,
                            'endDate' => $endDate,
                        ]),
                    ]);
            }

            // Check if requested days exceed available balance
            $availableLeaves = $leaveType->max_days_per_year - $usedLeaves;
            if ($totalDays > $availableLeaves) {
                return redirect()
                    ->back()
                    ->withErrors([
                        'start_date' => __('Insufficient leave balance. Available: :available days, Requested: :requested days', [
                            'available' => $availableLeaves,
                            'requested' => $totalDays,
                        ]),
                    ]);
            }

            $leaveapplication->employee_id = (int) $validated['employee_id'];
            $leaveapplication->leave_type_id = (int) $validated['leave_type_id'];
            $leaveapplication->start_date = $validated['start_date'];
            $leaveapplication->end_date = $validated['end_date'];
            $leaveapplication->total_days = $totalDays;
            $leaveapplication->reason = $validated['reason'];
            $leaveapplication->is_half_day = $validated['is_half_day'] ?? false;
            $leaveapplication->half_day_type = $validated['half_day_type'] ?? null;
            
            if($request->hasFile('document_file')){
                $filenameWithExt = $request->file('document_file')->getClientOriginalName();
                $filename        = pathinfo($filenameWithExt, PATHINFO_FILENAME);
                $extension       = $request->file('document_file')->getClientOriginalExtension();
                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                $upload = upload_file($request, 'document_file', $fileNameToStore, 'leave_applications');
                if($upload['flag'] == 1)
                {
                    if($leaveapplication->document){
                        delete_file($leaveapplication->document);
                    }
                    
                    $leaveapplication->document = $upload['url'];
                }
                else
                {
                    return redirect()->back()->with('error', $upload['msg']);
                }
            }
            
            $leaveapplication->save();

            UpdateLeaveApplication::dispatch($request, $leaveapplication);

            return redirect()->back()->with('success', __('The leave application details are updated successfully.'));
        } else {
            return redirect()->route('hrm.leave-applications.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(LeaveApplication $leaveapplication)
    {
        if (Auth::user()->can('delete-leave-applications')) {
            DestroyLeaveApplication::dispatch($leaveapplication);
            $leaveapplication->delete();

            return redirect()->back()->with('success', __('The leave application has been deleted.'));
        } else {
            return redirect()->route('hrm.leave-applications.index')->with('error', __('Permission denied'));
        }
    }

    public function updateStatus(Request $request, LeaveApplication $leaveapplication)
    {
        if (Auth::user()->can('manage-leave-status')) {
            // Company check (approved 2026-12-22): a leave of another company is never changed.
            abort_unless((int) $leaveapplication->created_by === (int) creatorId(), 404);
            // HR Advanced guard (approved 2026-12-22): a leave inside an HR form approval chain is decided through the chain.
            if (class_exists(\Workdo\HrAdvanced\Services\LeaveChainGuard::class)
                && ($blocked = \Workdo\HrAdvanced\Services\LeaveChainGuard::reason((int) creatorId(), (int) $leaveapplication->id))) {
                return redirect()->back()->with('error', $blocked);
            }
            $request->validate([
                'status' => 'required|in:pending,approved,rejected',
                'approver_comment' => 'nullable|string',
            ]);

            $leaveapplication->status = $request->status;
            $leaveapplication->approver_comment = $request->approver_comment;

            if ($request->status === 'approved') {
                $leaveapplication->approved_by = Auth::id();
                $leaveapplication->approved_at = now();
            }

            $leaveapplication->save();

            UpdateLeaveStatus::dispatch($request, $leaveapplication);
            if(company_setting('Leave Status') == 'on') {
                $emailData = [
                    'employee_name' => $leaveapplication->employee->name ?? null,
                    'leave_type'    => $leaveapplication->leave_type->name ?? null,
                    'start_date'    => $leaveapplication->start_date ? \Carbon\Carbon::parse($leaveapplication->start_date)->format('d M Y') : null,
                    'end_date'      => $leaveapplication->end_date ? \Carbon\Carbon::parse($leaveapplication->end_date)->format('d M Y') : null,
                    'total_days'    => $leaveapplication->total_days ?? null,
                    'reason'        => $leaveapplication->reason ?? null,
                    'status'        => $leaveapplication->status ?? null,
                ];
                $message = EmailTemplate::sendEmailTemplate('Leave Status', [$leaveapplication->employee->email ?? null], $emailData);
                if($message['is_success'] == false && !empty($message['error'])) {
                    return back()
                        ->with('success', __('The leave application status has been updated successfully.'))
                        ->with('error', $message['error']);
                }
            }

            return redirect()->back()->with('success', __('The leave application status has been updated successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function getLeaveBalance($employeeId, $leaveTypeId)
    {
        if (Auth::user()->can('view-leave-applications')) {
            $leaveType = LeaveType::where('created_by', creatorId())->find($leaveTypeId);
            if (!$leaveType) {
                return response()->json(['error' => 'Invalid leave type'], 404);
            }

            $currentYear = date('Y');
            $baseQuery = LeaveApplication::where('employee_id', $employeeId)->where('leave_type_id', $leaveTypeId)->whereYear('start_date', $currentYear);

            // Exclude current leave application if editing
            if (request('exclude_id')) {
                $baseQuery->where('id', '!=', request('exclude_id'));
            }

            $approvedLeaves = (clone $baseQuery)->where('status', 'approved')->sum('total_days');
            $pendingLeaves = (clone $baseQuery)->where('status', 'pending')->sum('total_days');
            $usedLeaves = $approvedLeaves + $pendingLeaves;
            $availableLeaves = $leaveType->max_days_per_year - $usedLeaves;

            return response()->json([
                'total_leaves' => $leaveType->max_days_per_year,
                'approved_leaves' => $approvedLeaves,
                'pending_leaves' => $pendingLeaves,
                'used_leaves' => $usedLeaves,
                'available_leaves' => $availableLeaves,
            ]);
        } else {
            return response()->json([], 403);
        }
    }

    public function getLeaveTypesByEmployee($employeeId)
    {
        if (Auth::user()->can('view-leave_types')) {
            $leave_types = LeaveType::where('employee_id', $employeeId)->where('created_by', creatorId())->select('id', 'name')->get();

            return response()->json($leave_types);
        } else {
            return response()->json([], 403);
        }
    }

    public function getEmployeeShift($employeeId)
    {
        if (Auth::user()->can('view-leave-applications')) {
            $employee = Employee::with('shiftData')->where('user_id', $employeeId)->where('created_by', creatorId())->first();
            
            if (!$employee) {
                return response()->json(['error' => 'Employee not found'], 404);
            }
            
            if ($employee->shiftData) {
                return response()->json([
                    'start_time' => $employee->shiftData->start_time ?? '',
                    'end_time' => $employee->shiftData->end_time ?? '',
                    'break_start_time' => $employee->shiftData->break_start_time ?? '',
                    'break_end_time' => $employee->shiftData->break_end_time ?? '',
                ]);
            }
            
            return response()->json(['error' => 'Employee has no shift assigned'], 404);
        } else {
            return response()->json(['error' => 'Permission denied'], 403);
        }
    }

    public function calendar()
    {
        if (Auth::user()->can('manage-leave-applications')) {
            $leaveapplications = LeaveApplication::query()
                ->with(['employee', 'leave_type', 'approved_by'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-leave-applications')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-leave-applications')) {
                        $q->where('creator_id', Auth::id())->orWhere('employee_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('employee_id'), fn($q) => $q->where('employee_id', request('employee_id')))
                ->when(request('leave_type_id'), fn($q) => $q->where('leave_type_id', request('leave_type_id')))
                ->when(request('month'), function ($q) {
                    $month = request('month');
                    if (str_contains($month, '-')) {
                        [$year, $monthNum] = explode('-', $month);
                        $startOfMonth = $year . '-' . $monthNum . '-01';
                        $endOfMonth = date('Y-m-t', strtotime($startOfMonth));
                        $q->whereDate('start_date', '<=', $endOfMonth)
                          ->whereDate('end_date', '>=', $startOfMonth);
                    }
                })
                ->orderBy('start_date', 'desc')
                ->get()
                ->map(function ($leave) {
                    $statusColors = [
                        'pending' => '#fbbf24',
                        'approved' => '#34d399',
                        'rejected' => '#f87171'
                    ];
                    $color = $leave->leave_type->color ?? '#3b82f6';
                    $borderColor = $statusColors[$leave->status] ?? '#3b82f6';

                    $title = ($leave->employee->name ?? 'Unknown') . ' - ' . ($leave->leave_type->name ?? '-');

                    $approvedByData = null;
                    if ($leave->approved_by) {
                        if (is_object($leave->approved_by)) {
                            $approvedByData = ['id' => $leave->approved_by->id, 'name' => $leave->approved_by->name];
                        } else {
                            $approver = User::find($leave->approved_by);
                            $approvedByData = $approver ? ['id' => $approver->id, 'name' => $approver->name] : null;
                        }
                    }

                    return [
                        'id' => $leave->id,
                        'title' => $title,
                        'startDate' => $leave->start_date->format('Y-m-d'),
                        'endDate' => $leave->end_date->format('Y-m-d'),
                        'time' => '',
                        'color' => $borderColor,
                        'borderColor' => $borderColor,
                        'status' => $leave->status,
                        'leaveType' => $leave->leave_type->name ?? '-',
                        'leaveTypeColor' => $color,
                        'totalDays' => $leave->total_days,
                        'reason' => $leave->reason,
                        'isPaid' => $leave->leave_type->is_paid ?? false,
                        'employeeName' => $leave->employee->name ?? 'Unknown',
                        'approvedBy' => $approvedByData,
                        'approvedAt' => $leave->approved_at,
                        'approverComment' => $leave->approver_comment,
                        'createdAt' => $leave->created_at,
                        'attachment' => $leave->attachment,
                        'employeeId' => $leave->employee_id,
                        'leaveTypeId' => $leave->leave_type_id,
                        'isHalfDay' => $leave->is_half_day ?? false,
                        'halfDayType' => $leave->half_day_type ?? null,
                    ];
                });

            $stats = [
                'total' => $leaveapplications->count(),
                'pending' => $leaveapplications->where('status', 'pending')->count(),
                'approved' => $leaveapplications->where('status', 'approved')->count(),
                'rejected' => $leaveapplications->where('status', 'rejected')->count(),
                'upcoming' => $leaveapplications->where('startDate', '>=', now()->format('Y-m-d'))->where('status', 'approved')->count(),
            ];

            return Inertia::render('Hrm/LeaveApplications/Calendar', [
                'leaveEvents' => $leaveapplications,
                'employees' => $this->getFilteredEmployees(),
                'leavetypes' => LeaveType::where('created_by', creatorId())->select('id', 'name', 'color')->get(),
                'stats' => $stats,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    private function getFilteredEmployees()
    {
        $employeeQuery = Employee::where('created_by', creatorId());

        if (Auth::user()->can('manage-own-leave-applications') && !Auth::user()->can('manage-any-leave-applications')) {
            $employeeQuery->where(function ($q) {
                $q->where('creator_id', Auth::id())->orWhere('user_id', Auth::id());
            });
        }

        return User::emp([], ['hr'])->where('created_by', creatorId())
            ->whereIn('id', $employeeQuery->pluck('user_id'))
            ->select('id', 'name')->get();
    }
}
