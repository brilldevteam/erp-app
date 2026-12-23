<?php

namespace Workdo\HrAdvanced\Services\Forms;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrDocument;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeaveDetail;
use Workdo\HrAdvanced\Services\Exit\OpenCustomerOrdersService;
use Workdo\HrAdvanced\Services\Leave\RejoinService;
use Workdo\HrAdvanced\Services\Money\EndOfServiceCalculator;
use Workdo\HrAdvanced\Services\Money\LoanBalanceService;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Fills the "employee" block of a form from the employee master. It NEVER fails and never returns an error string:
 * anything missing is null (the screen and the PDF show "-"). Every lookup is wrapped so one broken source cannot break a form.
 *
 * Keys: name, name_ar, employee_no, job_title, id_profession, department, branch, establishment, establishment_ar, company_id,
 * nationality, gender, joining_date, qid_number, qid_expiry, passport_number, passport_expiry, basic_salary, total_salary,
 * years_of_service, eos_estimate, iban, superior_name, last_annual_{from,to,days,delay}, last_emergency_{from,to,days,delay},
 * loan_open_balance, loan_count_two_years, loan_total_two_years, loan_history_two_years (loans of the last 24 months; Release 4),
 * open_orders_count, open_orders_balance, open_orders_list (customers with unpaid invoices of this employee, Release 4),
 * last_return_date, and for forms linked to a leave: leave_kind, leave_from, leave_to, leave_days, delay_days.
 * Dates are Y-m-d strings, money and counts are numbers.
 */
class FormLookupService
{
    /** Values hidden from users without view-hra-sensitive-data (screen and PDF). */
    public const SENSITIVE = ['qid_number', 'passport_number', 'basic_salary', 'total_salary', 'eos_estimate', 'iban', 'loan_open_balance', 'loan_total_two_years', 'loan_history_two_years'];

    public const KEYS = [
        'name', 'name_ar', 'employee_no', 'job_title', 'id_profession', 'department', 'branch', 'establishment', 'establishment_ar', 'company_id',
        'nationality', 'gender', 'joining_date', 'qid_number', 'qid_expiry', 'passport_number', 'passport_expiry', 'basic_salary', 'total_salary',
        'years_of_service', 'eos_estimate', 'iban', 'superior_name',
        'last_annual_from', 'last_annual_to', 'last_annual_days', 'last_annual_delay',
        'last_emergency_from', 'last_emergency_to', 'last_emergency_days', 'last_emergency_delay',
        'last_return_date', 'leave_kind', 'leave_from', 'leave_to', 'leave_days', 'delay_days',
        'loan_open_balance', 'loan_count_two_years', 'loan_total_two_years', 'loan_history_two_years',
        'open_orders_count', 'open_orders_balance', 'open_orders_list',
    ];

    public function __construct(private RejoinService $rejoin)
    {
    }

    /**
     * @param array $context leave?: HrLeaveDetail (the leave the form is about), actual_return_date?: Y-m-d (re-joining forms)
     * @return array<string, mixed> all KEYS, raw (unmasked) values
     */
    public function forEmployee(int $companyId, Employee|int|null $employee, array $context = []): array
    {
        $out = array_fill_keys(self::KEYS, null);
        try {
            if (is_int($employee)) {
                $employee = Employee::where('created_by', $companyId)->where('id', $employee)->first();
            }
            if (!$employee || (int) $employee->created_by !== $companyId) {
                return $out;
            }
            $this->fill($out, 'basic', fn () => $this->basic($companyId, $employee));
            $this->fill($out, 'documents', fn () => $this->documents($companyId, $employee));
            $this->fill($out, 'history', fn () => $this->leaveHistory($companyId, $employee));
            $this->fill($out, 'leave', fn () => $this->linkedLeave($companyId, $context));
            $this->fill($out, 'loans', fn () => $this->loans($companyId, $employee));
            $this->fill($out, 'orders', fn () => $this->openOrders($companyId, $employee));
        } catch (\Throwable $e) {
            report($e);
        }

        return $out;
    }

    /** Masks the sensitive values for a viewer without view-hra-sensitive-data. */
    public function maskFor(array $values, ?User $viewer): array
    {
        if (SensitiveDataMasker::canView($viewer)) {
            return $values;
        }
        foreach (self::SENSITIVE as $key) {
            if (array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '') {
                $values[$key] = SensitiveDataMasker::mask($values[$key]);
            }
        }

        return $values;
    }

    private function fill(array &$out, string $part, callable $loader): void
    {
        try {
            foreach ((array) $loader() as $key => $value) {
                if (array_key_exists($key, $out)) {
                    $out[$key] = $value;
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function basic(int $companyId, Employee $employee): array
    {
        $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->first();
        $master = fn (?int $id, string $column = 'name_en') => $id ? DB::table('hra_masters')->where('id', $id)->where('created_by', $companyId)->value($column) : null;
        $est = $profile?->establishment_id ? DB::table('hra_establishments')->where('id', $profile->establishment_id)->where('created_by', $companyId)->first() : null;
        $department = $employee->department_id ? DB::table('departments')->where('id', $employee->department_id)->where('created_by', $companyId)->value('department_name') : null;
        $branch = $employee->branch_id ? DB::table('branches')->where('id', $employee->branch_id)->where('created_by', $companyId)->value('branch_name') : null;
        $designation = $employee->designation_id ? DB::table('designations')->where('id', $employee->designation_id)->value('designation_name') : null;
        $joining = $employee->date_of_joining ? $employee->date_of_joining->format('Y-m-d') : null;
        $years = $joining ? round(max(0, (now()->timestamp - Carbon::parse($joining)->timestamp) / (86400 * 365.25)), 1) : null;
        $basic = $employee->basic_salary !== null ? (float) $employee->basic_salary : null;
        $allowances = $profile ? (float) $profile->accommodation_allowance + (float) $profile->transport_allowance + (float) $profile->other_allowance + (float) $profile->mobile_allowance : 0.0;
        $superior = $profile?->superior_employee_id
            ? DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')->where('e.id', $profile->superior_employee_id)->where('e.created_by', $companyId)->value('u.name')
            : null;

        return [
            'name' => $employee->user_id ? DB::table('users')->where('id', $employee->user_id)->value('name') : null,
            'name_ar' => $profile?->name_ar,
            'employee_no' => $employee->employee_id,
            'job_title' => $master($profile?->job_title_id) ?? $designation,
            'id_profession' => $master($profile?->id_profession_id),
            'department' => $department,
            'branch' => $branch,
            'establishment' => $est?->name_en,
            'establishment_ar' => $est?->name_ar,
            'company_id' => $est?->computer_card_number,
            'nationality' => $master($profile?->nationality_id),
            'gender' => $employee->gender,
            'joining_date' => $joining,
            'qid_number' => $employee->qid_number ?: null,
            'basic_salary' => $basic,
            'total_salary' => $basic !== null ? round($basic + $allowances, 2) : null,
            'years_of_service' => $years,
            // End-of-service estimate (display only): company settings, default basic / 30 x 21 days x years of service.
            'eos_estimate' => $basic !== null && $joining !== null ? EndOfServiceCalculator::estimate($companyId, $basic, $joining)['amount'] : null,
            'iban' => $profile?->iban,
            'superior_name' => $superior,
            'last_return_date' => $profile?->last_rejoin_date?->format('Y-m-d') ?? $joining,
        ];
    }

    /** Loan balance and the loans of the last two years (Release 4). */
    private function loans(int $companyId, Employee $employee): array
    {
        $balance = app(LoanBalanceService::class)->forEmployee($companyId, (int) $employee->id);
        $lines = array_map(fn ($l) => $l['date'] . ': ' . number_format($l['amount'], 2, '.', '') . ' (' . __('balance') . ' ' . number_format($l['balance'], 2, '.', '') . ', ' . $l['status'] . ')', $balance['last_two_years']);

        return [
            'loan_open_balance' => $balance['outstanding_balance'],
            'loan_count_two_years' => $balance['two_years_count'],
            'loan_total_two_years' => $balance['two_years_total'],
            'loan_history_two_years' => $lines ? implode('; ', $lines) : null,
        ];
    }

    /** Customers with unpaid invoices of the employee (clearance item "customers with open orders"). */
    private function openOrders(int $companyId, Employee $employee): array
    {
        $r = app(OpenCustomerOrdersService::class)->forEmployee($companyId, $employee);
        if (!$r['available']) {
            return [];
        }
        $byCustomer = [];
        foreach ($r['rows'] as $row) {
            $byCustomer[$row['customer']] = ($byCustomer[$row['customer']] ?? 0) + $row['balance'];
        }
        $lines = [];
        foreach ($byCustomer as $name => $sum) {
            $lines[] = $name . ' (' . number_format($sum, 2, '.', '') . ')';
        }

        return ['open_orders_count' => $r['count'], 'open_orders_balance' => $r['total_balance'], 'open_orders_list' => $lines ? implode('; ', $lines) : null];
    }

    private function documents(int $companyId, Employee $employee): array
    {
        $out = [];
        foreach (['qid' => 'qid', 'passport' => 'passport'] as $code => $prefix) {
            $typeId = HrDocumentType::forCompany($companyId)->where('code', $code)->value('id');
            $doc = $typeId ? HrDocument::forCompany($companyId)->current()->where('employee_id', $employee->id)->where('document_type_id', $typeId)->first() : null;
            if ($doc) {
                if ($doc->number) {
                    $out[$prefix . '_number'] = $doc->number;
                }
                $out[$prefix . '_expiry'] = $doc->expiry_date?->format('Y-m-d');
            }
        }

        return $out;
    }

    private function leaveHistory(int $companyId, Employee $employee): array
    {
        $out = [];
        foreach (['annual' => 'last_annual', 'emergency' => 'last_emergency'] as $kind => $prefix) {
            $row = DB::table('hra_leave_details as d')->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
                ->where('d.created_by', $companyId)->where('d.employee_id', $employee->id)->where('d.kind', $kind)->whereIn('d.state', ['approved', 'ended'])
                ->orderByDesc('a.start_date')->first(['a.start_date', 'a.end_date', 'd.days', 'd.delay_days']);
            if ($row) {
                $out[$prefix . '_from'] = substr((string) $row->start_date, 0, 10);
                $out[$prefix . '_to'] = substr((string) $row->end_date, 0, 10);
                $out[$prefix . '_days'] = (float) $row->days;
                $out[$prefix . '_delay'] = $row->delay_days !== null ? (float) $row->delay_days : null;
            }
        }

        return $out;
    }

    private function linkedLeave(int $companyId, array $context): array
    {
        $detail = $context['leave'] ?? null;
        if (!$detail instanceof HrLeaveDetail) {
            return [];
        }
        $application = $detail->application;
        if (!$application) {
            return [];
        }
        $delay = $detail->delay_days !== null ? (float) $detail->delay_days : null;
        $return = $context['actual_return_date'] ?? null;
        if ($return && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $return)) {
            try {
                $delay = (float) $this->rejoin->delayDays($companyId, $detail, $application->end_date->format('Y-m-d'), (string) $return);
            } catch (\Throwable) {
                // keep the recorded delay
            }
        }

        return [
            'leave_kind' => $detail->kind,
            'leave_from' => $application->start_date->format('Y-m-d'),
            'leave_to' => $application->end_date->format('Y-m-d'),
            'leave_days' => (float) $detail->days,
            'delay_days' => $delay,
        ];
    }
}
