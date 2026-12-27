<?php

namespace Workdo\DoubleEntry\Services;

use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Shakir Step 5 stage S5 (PROVISIONAL): end-of-service gratuity preview.
 *
 * For each employee the user may see, the gratuity accrued on a date is worked out from a formula the
 * company sets: monthly basic salary / daily divisor x gratuity days per year x years of service, with a
 * minimum service and a choice of whole or pro-rated years, for the employment types in scope. It is not
 * a Qatar legal calculation: the formula and every input are waiting for validation. Nothing is posted,
 * no payable is created and payroll is not changed.
 *
 * Missing or inconsistent data (no joining date, no basic salary, birth after joining, leaving before
 * joining, formula not set) makes the amount Unknown: it is never counted as 0.
 */
class GratuityPreview
{
    public const ENABLED = 'gratuity_preview_enabled';
    public const DAYS_PER_YEAR = 'gratuity_days_per_year';
    public const DIVISOR = 'gratuity_daily_divisor';            // '30' = monthly / 30; '365' = monthly x 12 / 365
    public const MINIMUM_YEARS = 'gratuity_minimum_years';
    public const PARTIAL_YEARS = 'gratuity_partial_years';      // 'prorate' or 'completed'
    public const TYPES = 'gratuity_employment_types';           // JSON list of employment types in scope

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company ?? creatorId());
    }

    /** @return array{days_per_year:?float, divisor:?string, minimum_years:?float, partial_years:?string, types:?array} null = not set */
    public static function formula(?int $company = null): array
    {
        $company ??= creatorId();
        $number = function (string $key) use ($company) {
            $value = company_setting($key, $company);

            return $value === null || $value === '' ? null : (float) $value;
        };
        $choice = fn (string $key, array $allowed) => in_array(company_setting($key, $company), $allowed, true) ? company_setting($key, $company) : null;
        $types = json_decode((string) company_setting(self::TYPES, $company), true);

        return [
            'days_per_year' => $number(self::DAYS_PER_YEAR),
            'divisor' => $choice(self::DIVISOR, ['30', '365']),
            'minimum_years' => $number(self::MINIMUM_YEARS),
            'partial_years' => $choice(self::PARTIAL_YEARS, ['prorate', 'completed']),
            'types' => is_array($types) && $types !== [] ? array_values($types) : null,
        ];
    }

    /** Employment types used by the company's employees, for the settings page. */
    public static function employmentTypes(int $company): array
    {
        return DB::table('employees')->where('created_by', $company)->whereNotNull('employment_type')->where('employment_type', '<>', '')
            ->distinct()->orderBy('employment_type')->pluck('employment_type')->all();
    }

    /** Whether the user may see employees (and their salary), and whether only their own. */
    public static function employeeAccess(): ?string
    {
        $user = Auth::user();
        if (!Route::has('hrm.employees.index') || !$user->can('manage-employees')) {
            return null;
        }

        return $user->can('manage-any-employees') ? 'any' : ($user->can('manage-own-employees') ? 'own' : null);
    }

    /** Finance report "Gratuity Preview (Provisional)". */
    public function preview(array $filters): array
    {
        $company = creatorId();
        $columns = [
            ['key' => 'employee', 'label' => __('Employee'), 'type' => 'text'],
            ['key' => 'type', 'label' => __('Employment Type'), 'type' => 'text'],
            ['key' => 'joined', 'label' => __('Date of Joining'), 'type' => 'text'],
            ['key' => 'service_end', 'label' => __('Service Counted To'), 'type' => 'text'],
            ['key' => 'years', 'label' => __('Years of Service'), 'type' => 'text'],
            ['key' => 'salary', 'label' => __('Monthly Basic Salary'), 'type' => 'money'],
            ['key' => 'daily', 'label' => __('Daily Rate'), 'type' => 'text'],
            ['key' => 'workings', 'label' => __('Calculation'), 'type' => 'text'],
            ['key' => 'amount', 'label' => __('Gratuity'), 'type' => 'money'],
            ['key' => 'status', 'label' => __('Needs a look'), 'type' => 'text'],
        ];
        if (!self::enabled($company)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('The gratuity preview is switched off for this company. A user with the right to manage it can switch it on on the Gratuity page.')]];
        }
        $access = Auth::user()->can('manage-gratuity-preview') ? self::employeeAccess() : null;
        if ($access === null) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Employees are not shown: you need the right to manage the gratuity preview and to see employees and their salaries.')]];
        }

        $date = CarbonImmutable::parse($filters['as_of_date'])->startOfDay();
        $f = self::formula($company);
        $formulaMissing = array_keys(array_filter($f, fn ($v) => $v === null));
        $user = Auth::user();
        $employees = DB::table('employees as e')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->where('e.created_by', $company)
            ->when($access === 'own', fn ($q) => $q->where(fn ($w) => $w->where('e.creator_id', $user->id)->orWhere('e.user_id', $user->id)))
            ->orderBy('u.name')->orderBy('e.id')
            ->get(['e.id', 'e.employee_id', 'e.user_id', 'e.date_of_joining', 'e.date_of_birth', 'e.employment_type', 'e.basic_salary', 'u.name']);
        // Leaving dates: approved terminations and accepted resignations (both keyed by the employee's user id).
        $userIds = $employees->pluck('user_id')->filter()->all();
        $leaving = [];
        foreach (DB::table('terminations')->where('created_by', $company)->where('status', 'approved')->whereIn('employee_id', $userIds)->whereNotNull('termination_date')->get(['employee_id', 'termination_date']) as $t) {
            $leaving[$t->employee_id][] = [substr((string) $t->termination_date, 0, 10), __('Termination')];
        }
        foreach (DB::table('resignations')->where('created_by', $company)->where('status', 'accepted')->whereIn('employee_id', $userIds)->get(['employee_id', 'last_working_date']) as $r) {
            $leaving[$r->employee_id][] = [substr((string) $r->last_working_date, 0, 10), __('Resignation')];
        }
        $link = Route::has('hrm.employees.edit') && $user->can('edit-employees');

        $rows = [];
        $known = 0.0;
        $unknown = $outOfScope = $below = $notJoined = 0;
        foreach ($employees as $e) {
            $problems = [];
            $joined = $e->date_of_joining ? CarbonImmutable::parse($e->date_of_joining)->startOfDay() : null;
            $salary = $e->basic_salary !== null && (float) $e->basic_salary > 0 ? (float) $e->basic_salary : null;
            if (!$joined) {
                $problems[] = __('No date of joining');
            }
            if ($salary === null) {
                $problems[] = __('No basic salary');
            }
            if ($e->date_of_birth && $joined && CarbonImmutable::parse($e->date_of_birth) >= $joined) {
                $problems[] = __('Date of birth is not before the date of joining');
            }
            if (!$e->employment_type) {
                $problems[] = __('No employment type');
            }
            // The earliest leaving date; it ends the service only if it is on or before the date.
            $leave = collect($leaving[$e->user_id] ?? [])->sortBy(0)->first();
            $end = $date;
            $endLabel = $date->toDateString();
            if ($leave) {
                if ($joined && CarbonImmutable::parse($leave[0]) < $joined) {
                    $problems[] = __(':type date :date is before the date of joining', ['type' => $leave[1], 'date' => $leave[0]]);
                } elseif (CarbonImmutable::parse($leave[0]) <= $date) {
                    $end = CarbonImmutable::parse($leave[0]);
                    $endLabel = $leave[0].' ('.$leave[1].')';
                } else {
                    $endLabel .= ' ('.__('leaving on :date', ['date' => $leave[0]]).')';
                }
            }
            $base = [
                'employee' => trim(($e->name ?? '').' '.($e->employee_id ? '('.$e->employee_id.')' : '')),
                'type' => (string) $e->employment_type,
                'joined' => $joined?->toDateString() ?? '',
                'service_end' => $endLabel,
                'salary' => $salary,
                '_link' => $link ? ['employee' => route('hrm.employees.edit', $e->id)] : [],
                '_user_id' => (int) $e->user_id,   // used by the G3b gratuity accrual run; not a column
            ];
            if ($joined && $joined > $date) {
                $notJoined++;
                $rows[] = $base + ['status' => __('Joins after the date: no service yet'), 'years' => '', 'amount' => null];
                continue;
            }
            if ($f['types'] !== null && $e->employment_type && !in_array($e->employment_type, $f['types'], true)) {
                $outOfScope++;
                $rows[] = $base + ['status' => __('Employment type not in scope of the formula'), 'years' => '', 'amount' => null];
                continue;
            }
            if ($formulaMissing) {
                $problems[] = __('Formula not complete: set it on the Gratuity page');
            }
            $days = $joined ? (int) round($joined->diffInDays($end, true)) : null;
            $years = $days !== null ? $days / 365 : null;
            $counted = $years === null ? null : ($f['partial_years'] === 'completed' ? floor($years) : $years);
            $yearsText = $years === null ? '' : number_format($years, 4).($f['partial_years'] === 'completed' ? ' ('.__('counted: :n', ['n' => (int) $counted]).')' : '');
            if ($problems) {
                $unknown++;
                $rows[] = $base + ['years' => $yearsText, 'amount' => null, 'status' => __('Unknown').': '.implode('; ', $problems), '_style' => 'warning'];
                continue;
            }
            $daily = $f['divisor'] === '30' ? $salary / 30 : $salary * 12 / 365;
            if ($years < $f['minimum_years']) {
                $below++;
                $amount = 0.0;
                $status = __('Below the minimum service of :n years', ['n' => $this->number($f['minimum_years'])]);
            } else {
                $amount = round($daily * $f['days_per_year'] * $counted, 2);
                $status = '';
            }
            $known += $amount;
            $rows[] = $base + [
                'years' => $yearsText,
                'daily' => number_format($daily, 4, '.', ''),
                'workings' => number_format($daily, 4, '.', '').' x '.$this->number($f['days_per_year']).' x '.($f['partial_years'] === 'completed' ? (int) $counted : number_format($counted, 4, '.', '')),
                'amount' => $amount,
                'status' => $status,
            ];
        }

        $incomplete = $unknown > 0;
        $rows[] = ['employee' => $incomplete ? __('Total (known values only)') : __('Total'), 'amount' => round($known, 2), '_style' => 'subtotal'];

        $divisorText = match ($f['divisor']) {
            '30' => __('monthly basic salary / 30'),
            '365' => __('monthly basic salary x 12 / 365'),
            default => __('Not set'),
        };
        $notes = [
            __('Provisional (Shakir Step 5): this is not a Qatar legal calculation. The formula, salary basis and scope are waiting for validation by the accounts team. Nothing is posted, no payable is created and payroll is not changed.'),
            __('Formula used: daily rate (:divisor) x :days gratuity days per year x years of service (:partial); minimum service :minimum years; employment types in scope: :types.', [
                'divisor' => $divisorText,
                'days' => $f['days_per_year'] === null ? __('Not set') : $this->number($f['days_per_year']),
                'partial' => match ($f['partial_years']) { 'prorate' => __('part years pro-rated'), 'completed' => __('completed years only'), default => __('Not set') },
                'minimum' => $f['minimum_years'] === null ? __('Not set') : $this->number($f['minimum_years']),
                'types' => $f['types'] === null ? __('Not set') : implode(', ', $f['types']),
            ]),
            __('Salary basis: the monthly basic salary on the employee record today (allowances are not included; salary history is not used). Service runs from the date of joining to the as-of date, or to an approved termination or accepted resignation on or before it. Years = days / 365. Unpaid leave is not deducted.'),
        ];
        if ($incomplete) {
            $notes[] = __('Employees with missing or inconsistent data show the gratuity as Unknown; it is not counted as 0. Totals marked "known values only" leave them out.');
        }
        if ($access === 'own') {
            $notes[] = __('Only the employees you may see are listed.');
        }

        return [
            'columns' => $columns,
            'rows' => $rows,
            'summary' => [
                ['label' => __('Employees listed'), 'value' => $employees->count(), 'type' => 'number'],
                ['label' => $incomplete ? __('Gratuity accrued (known values only)') : __('Gratuity accrued'), 'value' => round($known, 2), 'type' => 'money', 'warning' => $incomplete],
                ['label' => __('Employees with Unknown gratuity'), 'value' => $unknown, 'type' => 'number', 'warning' => $incomplete],
                ['label' => __('Below the minimum service'), 'value' => $below, 'type' => 'number'],
                ['label' => __('Not in scope'), 'value' => $outOfScope + $notJoined, 'type' => 'number'],
            ],
            'notes' => $notes,
        ];
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
