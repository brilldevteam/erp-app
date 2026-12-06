<?php

namespace Workdo\Hrm\Http\Controllers;

use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Http\Requests\StoreEmployeeRequest;
use Workdo\Hrm\Http\Requests\UpdateEmployeeRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Models\User;
use App\Services\UserCreationService;
use Spatie\Permission\Models\Role;
use Workdo\Hrm\Models\Branch;
use Workdo\Hrm\Models\Department;
use Workdo\Hrm\Models\Designation;
use Workdo\Hrm\Models\EmployeeDocumentType;
use Workdo\Hrm\Models\EmployeeDocument;
use Workdo\Hrm\Models\Shift;
use Workdo\Hrm\Events\CreateEmployee;
use Workdo\Hrm\Events\DestroyEmployee;
use Workdo\Hrm\Events\UpdateEmployee;
use Carbon\Carbon;
use Workdo\Hrm\Models\Attendance;
use Workdo\Hrm\Models\LeaveApplication;
use Workdo\Hrm\Models\LeaveType;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\Hrm\Services\PayrollCalculationService;

class EmployeeController extends Controller
{
    private $payrollCalculationService;

    public function __construct(PayrollCalculationService $payrollCalculationService)
    {
        $this->payrollCalculationService = $payrollCalculationService;
    }

    private function checkEmployeeAccess(Employee $employee)
    {
        if(Auth::user()->can('manage-any-employees')) {
            return $employee->created_by == creatorId();
        } elseif(Auth::user()->can('manage-own-employees')) {
            return ($employee->creator_id == Auth::id() || $employee->user_id == Auth::id());
        }
        return false;
    }
    public function index()
    {
        if (Auth::user()->can('manage-employees')) {
            $employees = Employee::query()
                ->with(['user:id,name,email,avatar,is_disable', 'branch', 'department', 'designation', 'shiftData'])
                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-employees')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-employees')) {
                        $q->where('creator_id',Auth::id())->orWhere('user_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('employee_id'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('employee_id', 'like', '%' . request('employee_id') . '%');
                        $query->orWhereHas('user', function($userQuery) {
                            $userQuery->where('name', 'like', '%' . request('employee_id') . '%');
                        });
                    });
                })
                ->when(request('branch_id') && request('branch_id') !== 'all', fn($q) => $q->where('branch_id', request('branch_id')))
                ->when(request('department_id') && request('department_id') !== 'all', fn($q) => $q->where('department_id', request('department_id')))
                ->when(request('employment_type') !== null && request('employment_type') !== '', fn($q) => $q->where('employment_type', request('employment_type')))
                ->when(request('gender') !== null && request('gender') !== '', fn($q) => $q->where('gender', request('gender')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            return Inertia::render('Hrm/Employees/Index', [
                'employees' => $employees,
                'users' => User::emp()->where('created_by', creatorId())->select('id', 'name')->get(),
                'branches' => Branch::where('created_by', creatorId())->select('id', 'branch_name')->get(),
                'departments' => Department::where('created_by', creatorId())->select('id', 'department_name', 'branch_id')->get(),
                'designations' => Designation::where('created_by', creatorId())->select('id', 'designation_name', 'branch_id', 'department_id')->get(),
                'shifts' => Shift::where('created_by', creatorId())->select('id', 'shift_name')->get(),
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function create()
    {
        if (Auth::user()->can('create-employees')) {
            return Inertia::render('Hrm/Employees/Create', [
                'users' => User::emp()->where('created_by', creatorId())->whereNotIn('id', Employee::where('created_by', creatorId())->pluck('user_id'))->select('id', 'name')->get(),
                'branches' => Branch::where('created_by', creatorId())->select('id', 'branch_name')->get(),
                'departments' => Department::where('created_by', creatorId())->select('id', 'department_name', 'branch_id')->get(),
                'designations' => Designation::where('created_by', creatorId())->select('id', 'designation_name', 'branch_id', 'department_id')->get(),
                'shifts' => Shift::where('created_by', creatorId())->select('id', 'shift_name')->get(),
                'documentTypes' => EmployeeDocumentType::where('created_by', creatorId())->select('id', 'document_name', 'is_required')->get(),
                'generatedEmployeeId' => Employee::generateEmployeeId(),
                // Roles for the "New" option, non employee roles are left out
                'roles' => Role::where('created_by', creatorId())->whereNotIn('name', (new User)->not_emp_type)->select('id', 'label')->get(),
            ]);
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

    public function store(StoreEmployeeRequest $request)
    {
        if (Auth::user()->can('create-employees')) {
            $validated = $request->validated();

            try {
                    if (UserCreationService::isNewUser($request)) {
                        $role = Role::find($validated['role_id']);
                        $userId = UserCreationService::createFromRequest($request, $role->name)->id;
                    } else {
                        $userId = $validated['user_id'];
                    }

                    $employee = new Employee();
                    $employee->employee_id = $validated['employee_id'];
                    $employee->date_of_birth = $validated['date_of_birth'];
                    $employee->gender = $validated['gender'];
                    $employee->shift = $validated['shift_id'];
                    $employee->date_of_joining = $validated['date_of_joining'];
                    $employee->employment_type = $validated['employment_type'];
                    $employee->address_line_1 = $validated['address_line_1'];
                    $employee->address_line_2 = $validated['address_line_2'];
                    $employee->city = $validated['city'];
                    $employee->state = $validated['state'];
                    $employee->country = $validated['country'];
                    $employee->postal_code = $validated['postal_code'];
                    $employee->emergency_contact_name = $validated['emergency_contact_name'];
                    $employee->emergency_contact_relationship = $validated['emergency_contact_relationship'];
                    $employee->emergency_contact_number = $validated['emergency_contact_number'];
                    $employee->bank_name = $validated['bank_name'];
                    $employee->account_holder_name = $validated['account_holder_name'];
                    $employee->account_number = $validated['account_number'];
                    $employee->bank_identifier_code = $validated['bank_identifier_code'];
                    $employee->bank_branch = $validated['bank_branch'];
                    $employee->tax_payer_id = $validated['tax_payer_id'];
                    $employee->basic_salary = $validated['basic_salary'];
                    $employee->hours_per_day = $validated['hours_per_day'];
                    $employee->days_per_week = $validated['days_per_week'];
                    $employee->rate_per_hour = $validated['rate_per_hour'];
                    $employee->user_id = $userId;
                    $employee->branch_id = $validated['branch_id'];
                    $employee->department_id = $validated['department_id'];
                    $employee->designation_id = $validated['designation_id'];

                    $employee->creator_id = Auth::id();
                    $employee->created_by = creatorId();
                    $employee->save();

                    // Load user relationship for email access
                    $employee->load('user');

           

                    // Store documents
                    if ($request->has('documents')) {
                        foreach ($request->input('documents', []) as $index => $document) {
                            if ($request->hasFile("documents.{$index}.file") && !empty($document['document_type_id'])) {
                                $file = $request->file("documents.{$index}.file");

                                $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                                $extension = $file->getClientOriginalExtension();
                                $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                                $upload = upload_file($request, "documents.{$index}.file", $fileNameToStore, 'employee_documents');

                                if (isset($upload['flag']) && $upload['flag'] == 1 && isset($upload['url'])) {
                                    EmployeeDocument::create([
                                        'user_id' => $employee->id,
                                        'document_type_id' => $document['document_type_id'],
                                        'file_path' => $upload['url'],
                                        'creator_id' => Auth::id(),
                                        'created_by' => creatorId(),
                                    ]);
                                }
                            }
                        }
                    }
                    
                CreateEmployee::dispatch($request, $employee);
            } catch (\Exception $e) {
                return back()->with('error', $e->getMessage());
            }

            return redirect()->route('hrm.employees.index')->with('success', __('The employee has been created successfully.'));
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

    public function edit(Employee $employee)
    {
        if (Auth::user()->can('edit-employees')) {
            if(!$this->checkEmployeeAccess($employee)) {
                return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
            }
            $employee->load('shiftData', 'user:id,name,email,mobile_no');
            $existingDocuments = EmployeeDocument::where('user_id', $employee->id)
                ->with('documentType')
                ->get()
                ->map(function ($doc) {
                    return [
                        'id' => $doc->id,
                        'document_type_id' => $doc->document_type_id,
                        'file_path' => $doc->file_path,
                        'document_name' => $doc->documentType->document_name ?? '',
                    ];
                });

            return Inertia::render('Hrm/Employees/Edit', [
                'employee' => $employee,
                'users' => User::emp()->where('created_by', creatorId())->select('id', 'name')->get(),
                'branches' => Branch::where('created_by', creatorId())->select('id', 'branch_name')->get(),
                'departments' => Department::where('created_by', creatorId())->select('id', 'department_name', 'branch_id')->get(),
                'designations' => Designation::where('created_by', creatorId())->select('id', 'designation_name', 'branch_id', 'department_id')->get(),
                'shifts' => Shift::where('created_by', creatorId())->select('id', 'shift_name')->get(),
                'documentTypes' => EmployeeDocumentType::where('created_by', creatorId())->select('id', 'document_name', 'is_required')->get(),
                'existingDocuments' => $existingDocuments,
            ]);
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdateEmployeeRequest $request, Employee $employee)
    {
        if (Auth::user()->can('edit-employees')) {
            $validated = $request->validated();
            $employee->date_of_birth = $validated['date_of_birth'];
            $employee->gender = $validated['gender'];
            $employee->shift = $validated['shift_id'];
            $employee->date_of_joining = $validated['date_of_joining'];
            $employee->employment_type = $validated['employment_type'];
            $employee->address_line_1 = $validated['address_line_1'];
            $employee->address_line_2 = $validated['address_line_2'];
            $employee->city = $validated['city'];
            $employee->state = $validated['state'];
            $employee->country = $validated['country'];
            $employee->postal_code = $validated['postal_code'];
            $employee->emergency_contact_name = $validated['emergency_contact_name'];
            $employee->emergency_contact_relationship = $validated['emergency_contact_relationship'];
            $employee->emergency_contact_number = $validated['emergency_contact_number'];
            $employee->bank_name = $validated['bank_name'];
            $employee->account_holder_name = $validated['account_holder_name'];
            $employee->account_number = $validated['account_number'];
            $employee->bank_identifier_code = $validated['bank_identifier_code'];
            $employee->bank_branch = $validated['bank_branch'];
            $employee->tax_payer_id = $validated['tax_payer_id'];
            $employee->basic_salary = $validated['basic_salary'];
            $employee->hours_per_day = $validated['hours_per_day'];
            $employee->days_per_week = $validated['days_per_week'];
            $employee->rate_per_hour = $validated['rate_per_hour'];
            $employee->branch_id = $validated['branch_id'];
            $employee->department_id = $validated['department_id'];
            $employee->designation_id = $validated['designation_id'];

            $employee->save();

            UserCreationService::updateUser($employee->user, $validated);

            // Handle document updates
            if ($request->has('documents')) {
                foreach ($request->input('documents', []) as $index => $document) {
                    if ($request->hasFile("documents.{$index}.file") && !empty($document['document_type_id'])) {
                        $file = $request->file("documents.{$index}.file");

                        $filename = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
                        $extension = $file->getClientOriginalExtension();
                        $fileNameToStore = $filename . '_' . time() . '.' . $extension;

                        $upload = upload_file($request, "documents.{$index}.file", $fileNameToStore, 'employee_documents');

                        if (isset($upload['flag']) && $upload['flag'] == 1 && isset($upload['url'])) {
                            EmployeeDocument::create([
                                'user_id' => $employee->id,
                                'document_type_id' => $document['document_type_id'],
                                'file_path' => $upload['url'],
                                'creator_id' => Auth::id(),
                                'created_by' => creatorId(),
                            ]);
                        }
                    }
                }
            }
            UpdateEmployee::dispatch($request, $employee);

            return redirect()->route('hrm.employees.index')->with('success', __('The employee details are updated successfully.'));
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

    public function destroy(Employee $employee)
    {
        if (Auth::user()->can('delete-employees')) {
            DestroyEmployee::dispatch($employee);
            $employee->delete();

            return redirect()->back()->with('success', __('The employee has been deleted.'));
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

   public function show(Employee $employee)
    {
        if (Auth::user()->can('view-employees')) {
            if(!$this->checkEmployeeAccess($employee)) {
                return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
            }
            $employee->load(['user:id,name,email,avatar', 'branch:id,branch_name', 'department:id,department_name', 'designation:id,designation_name', 'shiftData']);
            $documents = EmployeeDocument::where('user_id', $employee->id)
                ->with('documentType')
                ->get()
                ->map(function($doc) {
                    return [
                        'id' => $doc->id,
                        'document_type_id' => $doc->document_type_id,
                        'file_path' => $doc->file_path,
                        'document_name' => $doc->documentType->document_name ?? '',
                    ];
                });

            $now = Carbon::now();
            $startOfMonth = $now->copy()->startOfMonth();
            $endOfMonth = $now->copy()->endOfMonth();
            $yesterday = $now->copy()->subDay()->format('Y-m-d');

            $userId = $employee->user_id;

            // Fetch leave records for current month
            $leaves = LeaveApplication::where('employee_id', $userId)
                ->with('leave_type')
                ->whereDate('start_date', '>=', $startOfMonth)
                ->whereDate('end_date', '<=', $endOfMonth)
                ->where('created_by', creatorId())
                ->whereIn('status', ['approved', 'pending'])
                ->orderBy('start_date', 'desc')
                ->get()
                ->map(function($leave) {
                    return [
                        'id' => $leave->id,
                        'employee_id' => $leave->employee_id,
                        'leave_type_id' => $leave->leave_type_id,
                        'start_date' => $leave->start_date,
                        'end_date' => $leave->end_date,
                        'total_days' => $leave->total_days,
                        'reason' => $leave->reason,
                        'status' => $leave->status,
                        'is_half_day' => $leave->is_half_day,
                        'half_day_type' => $leave->half_day_type,
                        'leave_type' => $leave->leave_type ? [
                            'id' => $leave->leave_type->id,
                            'name' => $leave->leave_type->name,
                        ] : null,
                    ];
                })
                ->toArray();

            // Fetch attendance records for current month - only for this employee and current user's organization
            $attendances = Attendance::where('employee_id', $userId)
                ->where('created_by', creatorId())
                ->with('shift')
                ->whereDate('date', '>=', $startOfMonth)
                ->whereDate('date', '<=', $now->format('Y-m-d'))
                ->orderBy('date', 'desc')
                ->get()
                ->map(function($attendance) {
                    return [
                        'id' => $attendance->id,
                        'employee_id' => $attendance->employee_id,
                        'date' => $attendance->date,
                        'clock_in' => $attendance->clock_in,
                        'clock_out' => $attendance->clock_out,
                        'status' => $attendance->status,
                        'shift_id' => $attendance->shift_id,
                        'overtime_hours' => $attendance->overtime_hours ?? 0,
                        'shift' => $attendance->shift ? [
                            'id' => $attendance->shift->id,
                            'shift_name' => $attendance->shift->shift_name,
                        ] : null,
                    ];
                })
                ->toArray();

            // Use the same calculation engine as payroll so summary cards stay consistent.
            $summary = $this->payrollCalculationService->calculateAttendanceSummary(
                $employee,
                $startOfMonth,
                $endOfMonth,
                $yesterday
            );

            // Count approved half-day leaves in current month (accurate source of truth)
            $halfDaysLeaves = LeaveApplication::where('employee_id', $userId)
                ->where('status', 'approved')
                ->where('is_half_day', true)
                ->whereDate('start_date', '>=', $startOfMonth)
                ->whereDate('end_date', '<=', $endOfMonth)
                ->where('created_by', creatorId())
                ->count();

            $baseQuery = Attendance::where('employee_id', $userId)
                ->whereDate('date', '>=', $startOfMonth)
                ->whereDate('date', '<=', $endOfMonth);

            $lateArrivals = Attendance::where('attendances.employee_id', $userId)
                ->whereDate('attendances.date', '>=', $startOfMonth)
                ->whereDate('attendances.date', '<=', $endOfMonth)
                ->whereNotNull('attendances.clock_in')
                ->join('shifts', 'attendances.shift_id', '=', 'shifts.id')
                ->whereRaw("TIME(attendances.clock_in) > TIME(shifts.start_time)")
                ->count();

            $earlyExits = Attendance::where('attendances.employee_id', $userId)
                ->whereDate('attendances.date', '>=', $startOfMonth)
                ->whereDate('attendances.date', '<=', $endOfMonth)
                ->whereNotNull('attendances.clock_out')
                ->join('shifts', 'attendances.shift_id', '=', 'shifts.id')
                ->whereRaw("TIME(attendances.clock_out) < TIME(shifts.end_time)")
                ->count();

            $overtimeHours = (clone $baseQuery)->sum('overtime_hours') ?? 0;

            // Use half-day count from approved leave applications instead of attendance status
            $attendanceStats = [
                'present' => $summary['present_days'],
                'absent' => $summary['absent_days'],
                'half_days' => $halfDaysLeaves,
                'paid_leave' => $summary['paid_leave_days'],
                'unpaid_leave' => $summary['unpaid_leave_days'],
                'working_days' => $summary['working_days'],
                'late_arrivals' => $lateArrivals,
                'early_exits' => $earlyExits,
                'overtime' => round((float) $overtimeHours, 2),
                'total_records' => $summary['present_days'] + $summary['absent_days'] + $halfDaysLeaves + $summary['paid_leave_days'] + $summary['unpaid_leave_days'],
                'month' => $now->format('F Y'),
                'late_warning' => $lateArrivals > 0 ? $lateArrivals . ' late arrival' . ($lateArrivals > 1 ? 's' : '') . ' this month' : null,
            ];

            $currentYear = $now->year;
            $leaveTypes = LeaveType::where('created_by', creatorId())->get();
            $leaveBalances = [];

            foreach ($leaveTypes as $leaveType) {
                $usedLeaves = LeaveApplication::where('employee_id', $employee->user_id)
                    ->where('leave_type_id', $leaveType->id)
                    ->where('status', 'approved')
                    ->whereYear('start_date', $currentYear)
                    ->sum('total_days');

                $leaveBalances[] = [
                    'name' => $leaveType->name,
                    'used' => (int) $usedLeaves,
                    'total' => (int) $leaveType->max_days_per_year,
                    'color' => $leaveType->color ?? '#3b82f6',
                ];
            }

            // Get payslips from joining month to current month
            $joiningDate = Carbon::parse($employee->date_of_joining);
            $currentDate = Carbon::now();
            
            $payslips = PayrollEntry::where('employee_id', $employee->user_id)
                ->with(['payroll' => function($q) {
                    $q->select('id', 'title', 'payroll_frequency', 'pay_period_start', 'pay_period_end', 'pay_date', 'status');
                }])
                ->where('created_by', creatorId())
                ->where('created_at', '>=', $joiningDate->startOfMonth())
                ->where('created_at', '<=', $currentDate->endOfMonth())
                ->orderBy('created_at', 'desc')
                ->get()
                ->map(function($entry) use ($employee) {
                    $totalEarnings = $entry->basic_salary + $entry->total_allowances + $entry->total_manual_overtimes + $entry->attendance_overtime_amount;
                    $totalDeductions = $entry->total_deductions + $entry->total_loans;
                    
                    return [
                        'id' => $entry->id,
                        'payroll_id' => $entry->payroll_id,
                        'employee_id' => $entry->employee_id,
                        'basic_salary' => $entry->basic_salary,
                        'total_allowances' => $entry->total_allowances,
                        'total_manual_overtimes' => $entry->total_manual_overtimes,
                        'total_deductions' => $entry->total_deductions,
                        'total_loans' => $entry->total_loans,
                        'gross_pay' => $entry->gross_pay,
                        'net_pay' => $entry->net_pay,
                        'attendance_overtime_amount' => $entry->attendance_overtime_amount,
                        'attendance_overtime_rate' => $entry->attendance_overtime_rate,
                        'per_day_salary' => $entry->per_day_salary,
                        'unpaid_leave_deduction' => $entry->unpaid_leave_deduction,
                        'half_day_deduction' => $entry->half_day_deduction,
                        'absent_day_deduction' => $entry->absent_day_deduction,
                        'unpaid_holiday_deduction' => $entry->unpaid_holiday_deduction,
                        'unpaid_holiday_days' => $entry->unpaid_holiday_days,
                        'working_days' => $entry->working_days,
                        'present_days' => $entry->present_days,
                        'half_days' => $entry->half_days,
                        'absent_days' => $entry->absent_days,
                        'paid_leave_days' => $entry->paid_leave_days,
                        'unpaid_leave_days' => $entry->unpaid_leave_days,
                        'manual_overtime_hours' => $entry->manual_overtime_hours,
                        'attendance_overtime_hours' => $entry->attendance_overtime_hours,
                        'overtime_hours' => $entry->overtime_hours,
                        'allowances_breakdown' => $entry->allowances_breakdown,
                        'deductions_breakdown' => $entry->deductions_breakdown,
                        'manual_overtimes_breakdown' => $entry->manual_overtimes_breakdown,
                        'loans_breakdown' => $entry->loans_breakdown,
                        'leave_breakdown' => $entry->leave_breakdown,
                        'status' => $entry->status,
                        'month' => $entry->payroll?->pay_period_start,
                        'pay_period_start' => $entry->payroll?->pay_period_start,
                        'pay_period_end' => $entry->payroll?->pay_period_end,
                        'pay_date' => $entry->payroll?->pay_date,
                        'total_earnings' => $totalEarnings,
                        'total_deductions_with_loans' => $totalDeductions,
                        'employee' => [
                            'id' => $employee->id,
                            'name' => $employee->user->name,
                            'email' => $employee->user->email,
                            'user' => [
                                'name' => $employee->user->name,
                                'email' => $employee->user->email,
                            ],
                        ],
                        'payroll' => $entry->payroll ? [
                            'id' => $entry->payroll->id,
                            'title' => $entry->payroll->title,
                            'payroll_frequency' => $entry->payroll->payroll_frequency,
                            'pay_period_start' => $entry->payroll->pay_period_start,
                            'pay_period_end' => $entry->payroll->pay_period_end,
                            'pay_date' => $entry->payroll->pay_date,
                            'status' => $entry->payroll->status,
                        ] : null,
                    ];
                })
                ->toArray();

            return Inertia::render('Hrm/Employees/Show', [
                'employee' => $employee,
                'documents' => $documents,
                'attendanceStats' => $attendanceStats,
                'leaveBalances' => $leaveBalances,
                'payslips' => $payslips,
                'leaves' => $leaves,
                'attendances' => $attendances,
            ]);
        } else {
            return redirect()->route('hrm.employees.index')->with('error', __('Permission denied'));
        }
    }

    public function deleteDocument($employeeId, EmployeeDocument $document)
    {
        if (Auth::user()->can('edit-employees')) {
            if ($document->user_id != $employeeId) {
                return redirect()->back()->with('error', __('Document not found'));
            }

            delete_file($document->file_path);
            $document->delete();

            return redirect()->back()->with('success', __('The document has been deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function getEmployeeDetails($id)
    {
        $employee = Employee::where('user_id', $id)
            ->where('created_by', creatorId())
            ->select('id', 'user_id', 'branch_id', 'department_id', 'designation_id')
            ->first();

        if (!$employee) {
            return response()->json(['error' => __('Employee not found')], 404);
        }

        return response()->json($employee);
    }
}
