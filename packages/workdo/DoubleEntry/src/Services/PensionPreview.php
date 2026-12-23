<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Shakir Step 5 stage S6 (PROVISIONAL): monthly pension contribution preview.
 *
 * For each employee the user may see who is in service on the as-of date, the monthly contribution is the
 * monthly basic salary x the employee rate and x the employer rate the company enters, for the nationalities
 * the company puts in scope. It is not a Qatar legal calculation: scope, rates and salary basis wait for
 * validation. Nothing is posted, no payable is created and payroll is not changed.
 *
 * Eligibility comes only from employees.nationality_code, which users fill in by hand; it is never guessed
 * from the address, the passport or the QID. A missing nationality, salary, rate or scope makes the
 * contribution Unknown: it is never counted as 0.
 */
class PensionPreview
{
    public const ENABLED = 'pension_preview_enabled';
    public const NATIONALITIES = 'pension_nationalities';   // JSON list of ISO country codes in scope
    public const EMPLOYEE_RATE = 'pension_employee_rate';   // percent of monthly basic salary
    public const EMPLOYER_RATE = 'pension_employer_rate';   // percent of monthly basic salary

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** @return array{nationalities:?array, employee_rate:?float, employer_rate:?float} null = not set */
    public static function settings(?int $company = null): array
    {
        $company ??= creatorId();
        $rate = function (string $key) use ($company) {
            $value = company_setting($key, $company);

            return $value === null || $value === '' ? null : (float) $value;
        };
        $codes = json_decode((string) company_setting(self::NATIONALITIES, $company), true);

        return [
            'nationalities' => is_array($codes) && $codes !== [] ? array_values($codes) : null,
            'employee_rate' => $rate(self::EMPLOYEE_RATE),
            'employer_rate' => $rate(self::EMPLOYER_RATE),
        ];
    }

    /** Finance report "Pension Contribution Preview (Provisional)". */
    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'employee', 'label' => __('Employee'), 'type' => 'text'],
            ['key' => 'nationality', 'label' => __('Nationality'), 'type' => 'text'],
            ['key' => 'joined', 'label' => __('Date of Joining'), 'type' => 'text'],
            ['key' => 'salary', 'label' => __('Monthly Basic Salary'), 'type' => 'money'],
            ['key' => 'employee_part', 'label' => __('Employee Contribution'), 'type' => 'money'],
            ['key' => 'employer_part', 'label' => __('Employer Contribution'), 'type' => 'money'],
            ['key' => 'total', 'label' => __('Total Contribution'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The pension preview is switched off for this company. A user with the right to manage it can switch it on on the Pension page.')]];
        }
        $access = Auth::user()->can('manage-pension-preview') ? GratuityPreview::employeeAccess() : null;
        if ($access === null) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Employees are not shown: you need the right to manage the pension preview and to see employees and their salaries.')]];
        }

        $date = CarbonImmutable::parse($filters['as_of_date'])->startOfDay();
        $s = self::settings($company);
        $user = Auth::user();
        $employees = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.created_by', $company)
            ->when($access === 'own', fn ($q) => $q->where(fn ($w) => $w->where('e.creator_id', $user->id)->orWhere('e.user_id', $user->id)))
            ->orderBy('u.name')->orderBy('e.id')
            ->get(['e.id', 'e.employee_id', 'e.user_id', 'e.date_of_joining', 'e.nationality_code', 'e.basic_salary', 'u.name']);
        // Leaving dates: approved terminations and accepted resignations (both keyed by the employee's user id).
        $userIds = $employees->pluck('user_id')->filter()->all();
        $leaving = [];
        foreach (DB::table('terminations')->where('created_by', $company)->where('status', 'approved')->whereIn('employee_id', $userIds)->whereNotNull('termination_date')->get(['employee_id', 'termination_date']) as $t) {
            $leaving[$t->employee_id][] = substr((string) $t->termination_date, 0, 10);
        }
        foreach (DB::table('resignations')->where('created_by', $company)->where('status', 'accepted')->whereIn('employee_id', $userIds)->get(['employee_id', 'last_working_date']) as $r) {
            $leaving[$r->employee_id][] = substr((string) $r->last_working_date, 0, 10);
        }
        $link = Route::has('hrm.employees.edit') && $user->can('edit-employees');

        $rows = [];
        $knownEmployee = $knownEmployer = 0.0;
        $unknown = $notEligible = $notInService = $eligible = 0;
        foreach ($employees as $e) {
            $joined = $e->date_of_joining ? CarbonImmutable::parse($e->date_of_joining)->startOfDay() : null;
            $salary = $e->basic_salary !== null && (float) $e->basic_salary > 0 ? (float) $e->basic_salary : null;
            $code = $e->nationality_code ? strtoupper($e->nationality_code) : null;
            $base = [
                'employee' => trim(($e->name ?? '').' '.($e->employee_id ? '('.$e->employee_id.')' : '')),
                'nationality' => $code ?? '',
                'joined' => $joined?->toDateString() ?? '',
                'salary' => $salary,
                '_link' => $link ? ['employee' => route('hrm.employees.edit', $e->id)] : [],
            ];
            $left = collect($leaving[$e->user_id] ?? [])->sort()->first();
            if ($joined && $joined > $date) {
                $notInService++;
                $rows[] = $base + ['status' => __('Joins after the date: not in service')];
                continue;
            }
            if ($left && CarbonImmutable::parse($left) < $date) {
                $notInService++;
                $rows[] = $base + ['status' => __('Left on :date: not in service', ['date' => $left])];
                continue;
            }
            if ($code !== null && $s['nationalities'] !== null && !in_array($code, $s['nationalities'], true)) {
                $notEligible++;
                $rows[] = $base + ['status' => __('Nationality not in scope')];
                continue;
            }
            $problems = [];
            if ($code === null) {
                $problems[] = __('No nationality on the employee record');
            }
            if ($s['nationalities'] === null) {
                $problems[] = __('Nationalities in scope not set');
            }
            if (!$joined) {
                $problems[] = __('No date of joining');
            }
            if ($salary === null) {
                $problems[] = __('No basic salary');
            }
            if ($s['employee_rate'] === null || $s['employer_rate'] === null) {
                $problems[] = __('Rates not set: set them on the Pension page');
            }
            if ($problems) {
                $unknown++;
                $rows[] = $base + ['status' => __('Unknown').': '.implode('; ', $problems), '_style' => 'warning'];
                continue;
            }
            $eligible++;
            $employeePart = round($salary * $s['employee_rate'] / 100, 2);
            $employerPart = round($salary * $s['employer_rate'] / 100, 2);
            $knownEmployee += $employeePart;
            $knownEmployer += $employerPart;
            $rows[] = $base + ['employee_part' => $employeePart, 'employer_part' => $employerPart, 'total' => round($employeePart + $employerPart, 2), 'status' => ''];
        }

        $incomplete = $unknown > 0;
        $rows[] = [
            'employee' => $incomplete ? __('Total (known values only)') : __('Total'),
            'employee_part' => round($knownEmployee, 2), 'employer_part' => round($knownEmployer, 2), 'total' => round($knownEmployee + $knownEmployer, 2),
            '_style' => 'subtotal',
        ];
        $notes = [
            __('Provisional (Shakir Step 5): this is not a Qatar legal calculation. Scope, rates and salary basis are waiting for validation by the accounts team. Nothing is posted, no payable is created and payroll is not changed.'),
            __('Rates used: employee :employee, employer :employer of the monthly basic salary; nationalities in scope: :codes.', [
                'employee' => $s['employee_rate'] === null ? __('Not set') : $this->number($s['employee_rate']).'%',
                'employer' => $s['employer_rate'] === null ? __('Not set') : $this->number($s['employer_rate']).'%',
                'codes' => $s['nationalities'] === null ? __('Not set') : implode(', ', $s['nationalities']),
            ]),
            __('Salary basis: the monthly basic salary on the employee record today (allowances are not included; salary history is not used; no salary cap or minimum is applied). Amounts are for one month. Eligibility uses only the nationality entered on the employee record; it is never taken from the address, the passport or the QID.'),
        ];
        if ($incomplete) {
            $notes[] = __('Employees with missing data show the contribution as Unknown; it is not counted as 0. Totals marked "known values only" leave them out.');
        }
        if ($access === 'own') {
            $notes[] = __('Only the employees you may see are listed.');
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Employees listed'), 'value' => $employees->count(), 'type' => 'number'],
                ['label' => __('Employees in scope with known contribution'), 'value' => $eligible, 'type' => 'number'],
                ['label' => $incomplete ? __('Employee contributions (known values only)') : __('Employee contributions'), 'value' => round($knownEmployee, 2), 'type' => 'money', 'warning' => $incomplete],
                ['label' => $incomplete ? __('Employer contributions (known values only)') : __('Employer contributions'), 'value' => round($knownEmployer, 2), 'type' => 'money', 'warning' => $incomplete],
                ['label' => __('Employees with Unknown contribution'), 'value' => $unknown, 'type' => 'number', 'warning' => $incomplete],
                ['label' => __('Nationality not in scope'), 'value' => $notEligible, 'type' => 'number'],
                ['label' => __('Not in service on the date'), 'value' => $notInService, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
