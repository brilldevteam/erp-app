<?php

namespace Workdo\Hrm\Http\Controllers;

use App\Services\Audit\AuditTrail;
use Workdo\Hrm\Models\Payroll;
use Workdo\Hrm\Http\Requests\StorePayrollRequest;
use Workdo\Hrm\Http\Requests\UpdatePayrollRequest;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\PayrollEntry;
use Workdo\Hrm\Events\CreatePayroll;
use Workdo\Hrm\Events\UpdatePayroll;
use Workdo\Hrm\Events\DestroyPayroll;
use Workdo\Hrm\Events\DestroySalarySlip;
use Workdo\Hrm\Events\PaySalary;
use App\Models\EmailTemplate;
use Workdo\Hrm\Services\PayrollCalculationService;

class PayrollController extends Controller
{
    private $payrollCalculationService;

    public function __construct(PayrollCalculationService $payrollCalculationService)
    {
        $this->payrollCalculationService = $payrollCalculationService;
    }

    private function checkPayrollAccess(Payroll $payroll)
    {
        if(Auth::user()->can('manage-any-payrolls')) {
            return $payroll->created_by == creatorId();
        } elseif(Auth::user()->can('manage-own-payrolls')) {
            return $payroll->creator_id == Auth::id();
        }
        return false;
    }
    public function index()
    {
        if (Auth::user()->can('manage-payrolls')) {
            $payrolls = Payroll::query()

                ->where(function ($q) {
                    if (Auth::user()->can('manage-any-payrolls')) {
                        $q->where('created_by', creatorId());
                    } elseif (Auth::user()->can('manage-own-payrolls')) {
                        $q->where('creator_id', Auth::id());
                    } else {
                        $q->whereRaw('1 = 0');
                    }
                })
                ->when(request('title'), function ($q) {
                    $q->where(function ($query) {
                        $query->where('title', 'like', '%' . request('title') . '%');
                    });
                })
                ->when(request('payroll_frequency') !== null && request('payroll_frequency') !== '', fn($q) => $q->where('payroll_frequency', request('payroll_frequency')))
                ->when(request('status') !== null && request('status') !== '', fn($q) => $q->where('status', request('status')))
                ->when(request('sort'), fn($q) => $q->orderBy(request('sort'), request('direction', 'asc')), fn($q) => $q->latest())
                ->paginate(request('per_page', 10))
                ->withQueryString();

            // Company-wide totals for the summary cards, limited exactly like the list above.
            $payrollScope = Payroll::query()->where(function ($q) {
                if (Auth::user()->can('manage-any-payrolls')) {
                    $q->where('created_by', creatorId());
                } elseif (Auth::user()->can('manage-own-payrolls')) {
                    $q->where('creator_id', Auth::id());
                } else {
                    $q->whereRaw('1 = 0');
                }
            });
            $summary = [
                'total' => (clone $payrollScope)->count(),
                'draft' => (clone $payrollScope)->where('status', 'draft')->count(),
                'unpaid' => (clone $payrollScope)->where(fn ($q) => $q->whereNull('is_payroll_paid')->orWhere('is_payroll_paid', '!=', 'paid'))->count(),
                'paid_net' => (float) (clone $payrollScope)->where('is_payroll_paid', 'paid')->sum('total_net_pay'),
            ];

            return Inertia::render('Hrm/Payrolls/Index', [
                'payrolls' => $payrolls,
                'summary' => $summary,

            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function store(StorePayrollRequest $request)
    {
        if (Auth::user()->can('create-payrolls')) {
            $validated = $request->validated();
            $payroll = new Payroll();
            $payroll->title = $validated['title'];
            $payroll->payroll_frequency = $validated['payroll_frequency'];
            $payroll->pay_period_start = $validated['pay_period_start'];
            $payroll->pay_period_end = $validated['pay_period_end'];
            $payroll->pay_date = $validated['pay_date'];
            $payroll->notes = $validated['notes'];

            $payroll->creator_id = Auth::id();
            $payroll->created_by = creatorId();
            app(AuditTrail::class)->created(function () use ($request, $payroll) {
                $payroll->save();
                // The Account module saves the chosen bank account here.
                CreatePayroll::dispatch($request, $payroll);

                return $payroll;
            });

            return redirect()->route('hrm.payrolls.index')->with('success', __('The payroll has been created successfully.'));
        } else {
            return redirect()->route('hrm.payrolls.index')->with('error', __('Permission denied'));
        }
    }

    public function update(UpdatePayrollRequest $request, Payroll $payroll)
    {
        if (Auth::user()->can('edit-payrolls')) {
            $validated = $request->validated();
            // HR Advanced hook (approved 2026-12-22): a payroll cannot be completed or marked paid while approved HR items for its employees are unposted.
            if ((($validated['status'] ?? null) === 'completed' && $payroll->status !== 'completed') || (($validated['is_payroll_paid'] ?? null) === 'paid' && $payroll->is_payroll_paid !== 'paid')) {
                if ($blocked = $this->hrAdvancedUnposted($payroll)) {
                    return redirect()->back()->with('error', $blocked);
                }
            }
            $payroll->title = $validated['title'];
            $payroll->payroll_frequency = $validated['payroll_frequency'];
            $payroll->pay_period_start = $validated['pay_period_start'];
            $payroll->pay_period_end = $validated['pay_period_end'];
            $payroll->pay_date = $validated['pay_date'];
            $payroll->notes = $validated['notes'];
            $payroll->status = $validated['status'];
            $payroll->is_payroll_paid = $validated['is_payroll_paid'] ?? 'unpaid';
            app(AuditTrail::class)->record($payroll, 'changed', function () use ($request, $payroll) {
                $payroll->save();
                // The Account module saves the chosen bank account here.
                UpdatePayroll::dispatch($request, $payroll);
            });

            return redirect()->back()->with('success', __('The payroll details are updated successfully.'));
        } else {
            return redirect()->route('hrm.payrolls.index')->with('error', __('Permission denied'));
        }
    }

    public function show(Payroll $payroll)
    {
        if (Auth::user()->can('view-payrolls')) {
            if(!$this->checkPayrollAccess($payroll)) {
                return redirect()->route('hrm.payrolls.index')->with('error', __('Permission denied'));
            }
            $payroll->load(['payrollEntries' => function ($query) {
                if (Auth::user()->can('view-any-payrolls')) {
                    $query->with('employee.user')->where('created_by', creatorId());
                } elseif (Auth::user()->can('view-own-payrolls')) {
                    $query->with('employee.user')->where('employee_id', Auth::id());
                } else {
                    $query->whereRaw('1 = 0');
                }
            }]);

            return Inertia::render('Hrm/Payrolls/Show', [
                'payroll' => $payroll,
            ]);
        } else {
            return back()->with('error', __('Permission denied'));
        }
    }

    public function destroy(Payroll $payroll)
    {
        if (Auth::user()->can('delete-payrolls')) {
            // A paid salary is in the books, so its payslip stays. The payroll is locked by the audit record first, as when a salary is paid.
            $deleted = app(AuditTrail::class)->record($payroll, 'deleted', function () use ($payroll) {
                if ($payroll->payrollEntries()->where('status', 'paid')->lockForUpdate()->exists()) {
                    return false;
                }
                DestroyPayroll::dispatch($payroll);
                // HR Advanced hook: items this payroll used become pending again so the days are deducted in the next run.
                if (class_exists(\Workdo\HrAdvanced\Models\HrPayrollItem::class) && \Illuminate\Support\Facades\Schema::hasTable('hra_payroll_items')) {
                    \Workdo\HrAdvanced\Models\HrPayrollItem::forCompany((int) creatorId())->where('payroll_id', $payroll->id)->where('status', 'posted')
                        ->get()->each(fn ($item) => $item->update(['status' => 'pending', 'payroll_id' => null, 'posted_at' => null]));
                }
                // The payslips go with the payroll, each with its own record.
                foreach ($payroll->payrollEntries()->get() as $entry) {
                    app(AuditTrail::class)->record($entry, 'deleted', fn () => $entry->delete());
                }
                $payroll->delete();

                return true;
            });
            if (!$deleted) {
                return redirect()->back()->with('error', __('This payroll has paid salaries and cannot be deleted.'));
            }

            return redirect()->back()->with('success', __('The payroll has been deleted.'));
        } else {
            return redirect()->route('hrm.payrolls.index')->with('error', __('Permission denied'));
        }
    }

    public function runPayroll(Payroll $payroll)
    {
        if (Auth::user()->can('run-payrolls')) {

            try {
                // HR Advanced hook (approved 2026-12-21): do not run payroll while approved leaves still need HR input
                // (paid/unpaid split not filled in, or return date not recorded).
                if (class_exists(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
                    && \Illuminate\Support\Facades\Schema::hasTable('hra_leave_details')) {
                    $blocking = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
                        ->blockingForPeriod((int) creatorId(), $payroll->pay_period_start, $payroll->pay_period_end);
                    if (!empty($blocking)) {
                        return redirect()->back()->with('error', __('Payroll is blocked: :count approved leave(s) need HR to finish the paid/unpaid days or record the return (HR Advanced > Leave).', ['count' => count($blocking)]));
                    }
                }

                // All payslips and totals are saved, or none. The payroll is locked, so a second click waits and adds nothing twice.
                $result = app(AuditTrail::class)->record($payroll, 'processed', function () use ($payroll) {
                    $payroll->refresh();

                    // Calculate working days in pay period (excludes weekends and holidays)
                    $startDate = new \DateTime($payroll->pay_period_start);
                    $endDate = new \DateTime($payroll->pay_period_end);
                    $runDate = now()->format('Y-m-d');
                    
                    // Limit end date to one day before run date to exclude incomplete current day
                    $cutoffDate = new \DateTime($runDate);
                    $cutoffDate->sub(new \DateInterval('P1D'));
                    if ($cutoffDate < $startDate) {
                        $cutoffDate = $startDate;
                    }
                    if ($cutoffDate < $endDate) {
                        $endDate = $cutoffDate;
                    }
                    
                    $workingDays = $this->payrollCalculationService->getWorkingDays($startDate, $endDate);

                    if (empty($workingDays)) {
                        return null;
                    }

                    // Get all employees
                    $employees = Employee::with('user')->where('created_by', creatorId())->get();
                    $newEntriesCount = 0;

                    // HR Advanced (approved 2026-12-22): employees marked absconded have their pay frozen (no payslip is created).
                    $frozenEmployeeIds = [];
                    if (class_exists(\Workdo\HrAdvanced\Services\Exit\AbscondedService::class)) {
                        try {
                            $frozenEmployeeIds = app(\Workdo\HrAdvanced\Services\Exit\AbscondedService::class)->frozenEmployeeIds((int) creatorId());
                        } catch (\Throwable $e) {
                            $frozenEmployeeIds = [];
                        }
                    }

                    foreach ($employees as $employee) {
                        if (in_array((int) $employee->id, $frozenEmployeeIds, true)) {
                            continue;
                        }
                        // Check if payroll entry already exists for this employee
                        $existingEntry = PayrollEntry::where('payroll_id', $payroll->id)
                            ->where('employee_id', $employee->user_id)
                            ->first();

                        if (!$existingEntry) {
                            $this->payrollCalculationService->processEmployeePayroll($payroll, $employee, $workingDays, $startDate, $endDate, $runDate);
                            $newEntriesCount++;
                        }
                    }

                    // Calculate totals from entries
                    $entries = $payroll->payrollEntries;
                    $totalGrossPay = $entries->sum('gross_pay');
                    $totalDeductions = $entries->sum('total_deductions');
                    $totalNetPay = $entries->sum('net_pay');
                    $employeeCount = $entries->count();

                    // Update payroll totals
                    $payroll->update([
                        'status' => 'completed',
                        'total_gross_pay' => $totalGrossPay,
                        'total_deductions' => $totalDeductions,
                        'total_net_pay' => $totalNetPay,
                        'employee_count' => $employeeCount
                    ]);

                    return [$newEntriesCount, $entries];
                });
            } catch (\Exception $e) {
                return redirect()->back()->with('error', __('Failed to process payroll: :error', ['error' => $e->getMessage()]));
            }

            if ($result === null) {
                return redirect()->back()->with('error', __('Please configure working days first.'));
            }
            [$newEntriesCount, $entries] = $result;

            // The payroll is saved; a problem with an email must not undo it.
            try {
                // Send payroll processed email to each employee
                if (company_setting('Payroll Processed') == 'on') {
                    $payroll->load('payrollEntries.employee.user');
                    foreach ($payroll->payrollEntries as $entry) {
                        $emp = $entry->employee;
                        $emailData = [
                            'employee_name'           => $emp->user->name ?? null,
                            'title'                   => $payroll->title,
                            'payroll_frequency'       => ucfirst($payroll->payroll_frequency),
                            'pay_period_start'        => $payroll->pay_period_start ? \Carbon\Carbon::parse($payroll->pay_period_start)->format('d M Y') : null,
                            'pay_period_end'          => $payroll->pay_period_end ? \Carbon\Carbon::parse($payroll->pay_period_end)->format('d M Y') : null,
                            'pay_date'                => $payroll->pay_date ? \Carbon\Carbon::parse($payroll->pay_date)->format('d M Y') : null,
                            'basic_salary'            => number_format($entry->basic_salary, 2),
                            'total_allowances'        => number_format($entry->total_allowances, 2),
                            'total_deductions'        => number_format($entry->total_deductions, 2),
                            'total_loans'             => number_format($entry->total_loans, 2),
                            'gross_pay'               => number_format($entry->gross_pay, 2),
                            'net_pay'                 => number_format($entry->net_pay, 2),
                            'working_days'            => $entry->working_days,
                            'present_days'            => $entry->present_days,
                            'absent_days'             => $entry->absent_days,
                            'half_days'               => $entry->half_days,
                            'paid_leave_days'         => $entry->paid_leave_days,
                            'unpaid_leave_days'       => $entry->unpaid_leave_days,
                            'overtime_hours'          => $entry->overtime_hours,
                            'status'                  => ucfirst($entry->status),
                        ];
                        $message = EmailTemplate::sendEmailTemplate('Payroll Processed', [$emp->user->email ?? null], $emailData);
                        if($message['is_success'] == false && !empty($message['error'])) {
                            return back()
                                ->with('success', __('Payroll processed successfully.'))
                                ->with('error', $message['error']);
                        }
                    }
                }
            } catch (\Exception $e) {
                report($e);
            }

            if ($newEntriesCount > 0) {
                return redirect()->back()->with('success', __('Payroll processed successfully. New payslips created for :new employees. Total employees: :total', [
                    'new' => $newEntriesCount,
                    'total' => $entries->count(),
                ]));
            } else {
                return redirect()->back()->with('error', __('Payroll already processed. All employee payslips are created. Total employees: :count', [
                    'count' => $entries->count(),
                ]));
            }
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }



    public function destroyEntry(PayrollEntry $payrollEntry)
    {
        if (Auth::user()->can('delete-payslip')) {
            $payroll = Payroll::find($payrollEntry->payroll_id);
            $deleted = app(AuditTrail::class)->record($payroll, 'payslip_deleted', function () use ($payroll, $payrollEntry) {
                if (PayrollEntry::whereKey($payrollEntry->id)->lockForUpdate()->value('status') === 'paid') {
                    return false;
                }
                DestroySalarySlip::dispatch($payrollEntry);
                // Delete the entry
                app(AuditTrail::class)->record($payrollEntry, 'deleted', fn () => $payrollEntry->delete());

                // Recalculate totals from remaining entries
                $entries = $payroll->payrollEntries;
                $totalGrossPay = $entries->sum('gross_pay');
                $totalDeductions = $entries->sum('total_deductions');
                $totalNetPay = $entries->sum('net_pay');
                $employeeCount = $entries->count();

                // Update payroll totals
                $payroll->update([
                    'total_gross_pay' => $totalGrossPay,
                    'total_deductions' => $totalDeductions,
                    'total_net_pay' => $totalNetPay,
                    'employee_count' => $employeeCount
                ]);

                return true;
            });
            if (!$deleted) {
                return redirect()->back()->with('error', __('This salary is paid, so its payslip cannot be deleted.'));
            }

            return redirect()->back()->with('success', __('The Payroll Entry has been deleted.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    public function printPayslip(PayrollEntry $payrollEntry)
    {
        if (Auth::user()->can('download-payslip')) {
            $payrollEntry->load(['employee.user', 'employee.designation', 'payroll']);

            return Inertia::render('Hrm/Payrolls/payslip/Payslip', [
                'payrollEntry' => $payrollEntry,
            ]);
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }

    /** HR Advanced hook (approved 2026-12-22): message when approved HR items are still unposted for this payroll (optionally one user), else null. */
    private function hrAdvancedUnposted(Payroll $payroll, ?int $userId = null): ?string
    {
        // No period end (the column is nullable): there is no period to check, so do not block or fail.
        if (empty($payroll->pay_period_end) || !class_exists(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class) || !\Illuminate\Support\Facades\Schema::hasTable('hra_payroll_items')) {
            return null;
        }
        $count = app(\Workdo\HrAdvanced\Services\Leave\PayrollItemService::class)
            ->unpostedForPayroll((int) creatorId(), (int) $payroll->id, $payroll->pay_period_end, $userId);

        return $count > 0
            ? __('Payroll is blocked: :count approved HR item(s) for this period are not posted yet. Delete this payroll and run it again so they are included.', ['count' => $count])
            : null;
    }

    public function paySalary(Request $request, PayrollEntry $payrollEntry)
    {
        if (Auth::user()->can('pay-payslip')) {
            if ($blocked = $this->hrAdvancedUnposted($payrollEntry->payroll, (int) $payrollEntry->employee_id)) {
                return redirect()->back()->with('error', $blocked);
            }
            try {
                // Everything is saved or nothing is. The payroll is locked first, so salaries of one payroll are
                // paid one after the other and a second click cannot pay the same salary twice.
                $paid = DB::transaction(function () use ($request, $payrollEntry) {
                    $payroll = Payroll::whereKey($payrollEntry->payroll_id)->lockForUpdate()->first();
                    $locked = PayrollEntry::whereKey($payrollEntry->id)->lockForUpdate()->first();
                    if (!$locked || $locked->status === 'paid') {
                        return false;
                    }

                    app(AuditTrail::class)->record($locked, 'paid', function () use ($request, $locked) {
                        PaySalary::dispatch($request, $locked);
                        $locked->update(['status' => 'paid']);
                    });

                    // Check if all payroll entries are paid and update payroll status
                    $unpaidEntries = $payroll->payrollEntries()->where('status', '!=', 'paid')->count();
                    if ($unpaidEntries === 0) {
                        app(AuditTrail::class)->record($payroll, 'paid', fn () => $payroll->update(['is_payroll_paid' => 'paid']));
                    }

                    return true;
                }, 3);
            } catch (\Throwable $th) {
                return redirect()->back()->with('error', $th->getMessage());
            }

            if (!$paid) {
                return redirect()->back()->with('error', __('This salary is already paid.'));
            }

            return redirect()->back()->with('success', __('The salary has been paid successfully.'));
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
