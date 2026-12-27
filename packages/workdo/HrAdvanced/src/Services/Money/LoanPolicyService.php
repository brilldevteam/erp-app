<?php

namespace Workdo\HrAdvanced\Services\Money;

use Carbon\Carbon;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrLoan;

/**
 * Loan limits. EVERY limit is a company setting (MoneySettings): a limit applies only when its setting is set (not null / enabled).
 * Checked twice: when the loan form is submitted (violations become field errors for HR) and again at final approval
 * (violations refuse the approval unless the approver may override and gives a reason).
 *
 * A violation is {code, field, message, overridable}. Codes: invalid_instalment (never overridable: the numbers make no sense),
 * too_many_instalments_technical (never overridable: safety bound), max_amount, max_basic_multiple, max_eos_share, max_instalments,
 * one_open_loan, min_service. Rules that need data the employee record does not have (joining date, basic salary) are skipped.
 */
class LoanPolicyService
{
    /** Safety bound for the schedule size when HR set no instalment limit (a technical limit, not a business rule). */
    public const TECHNICAL_MAX_INSTALMENTS = 600;

    /** @return array<int, array{code: string, field: string, message: string, overridable: bool}> */
    public function check(int $companyId, Employee|int $employee, float $amount, float $instalment, ?int $ignoreLoanId = null, ?Carbon $asOf = null): array
    {
        $out = [];
        $amount = round($amount, 2);
        $instalment = round($instalment, 2);
        if (!$employee instanceof Employee) {
            $employee = Employee::where('created_by', $companyId)->find($employee);
        }
        if (!$employee || (int) $employee->created_by !== $companyId) {
            return [$this->v('invalid_employee', 'loan_amount', __('Employee not found.'), false)];
        }

        if ($amount <= 0) {
            $out[] = $this->v('invalid_instalment', 'loan_amount', __('The loan amount must be more than zero.'), false);
        }
        if ($instalment <= 0) {
            $out[] = $this->v('invalid_instalment', 'monthly_installment', __('The monthly instalment must be more than zero.'), false);
        } elseif ($amount > 0 && $instalment > $amount) {
            $out[] = $this->v('invalid_instalment', 'monthly_installment', __('The monthly instalment cannot be more than the loan amount.'), false);
        }
        if ($amount <= 0 || $instalment <= 0) {
            return $out;
        }

        $count = self::instalmentCount($amount, $instalment);
        $maxInstalments = MoneySettings::number($companyId, 'loan_max_instalments');
        if ($count > self::TECHNICAL_MAX_INSTALMENTS && ($maxInstalments === null || $maxInstalments > self::TECHNICAL_MAX_INSTALMENTS)) {
            $out[] = $this->v('too_many_instalments_technical', 'monthly_installment', __('The instalment is too small for this amount.'), false);
        }
        if ($maxInstalments !== null && $count > (int) $maxInstalments) {
            $out[] = $this->v('max_instalments', 'monthly_installment', __('The loan would need :n instalments; the limit is :max.', ['n' => $count, 'max' => (int) $maxInstalments]), true);
        }

        $maxAmount = MoneySettings::number($companyId, 'loan_max_amount');
        if ($maxAmount !== null && $amount > $maxAmount) {
            $out[] = $this->v('max_amount', 'loan_amount', __('The amount is more than the loan limit (:max).', ['max' => number_format($maxAmount, 2, '.', '')]), true);
        }

        $multiple = MoneySettings::number($companyId, 'loan_max_basic_multiple');
        $basic = $employee->basic_salary !== null ? (float) $employee->basic_salary : null;
        if ($multiple !== null && $basic !== null && $basic > 0 && $amount > round($basic * $multiple, 2)) {
            $out[] = $this->v('max_basic_multiple', 'loan_amount', __('The amount is more than :n x the basic salary.', ['n' => rtrim(rtrim(number_format($multiple, 2, '.', ''), '0'), '.')]), true);
        }

        $share = MoneySettings::number($companyId, 'loan_max_eos_share_percent');
        if ($share !== null && $basic !== null && $employee->date_of_joining) {
            $eos = EndOfServiceCalculator::estimate($companyId, $basic, $employee->date_of_joining->format('Y-m-d'), $asOf?->toDateString());
            if ($amount > round($eos['amount'] * $share / 100, 2)) {
                $out[] = $this->v('max_eos_share', 'loan_amount', __('The amount is more than :p% of the end-of-service estimate.', ['p' => rtrim(rtrim(number_format($share, 2, '.', ''), '0'), '.')]), true);
            }
        }

        if (MoneySettings::flag($companyId, 'loan_one_open_at_a_time')) {
            app(LoanPayrollService::class)->syncFromPayroll($companyId, false); // a loan payroll just finished is not open any more
            $open = HrLoan::forCompany($companyId)->where('employee_id', $employee->id)->open()->where('balance', '>', 0)
                ->when($ignoreLoanId, fn ($q) => $q->where('id', '!=', $ignoreLoanId))->exists();
            if ($open) {
                $out[] = $this->v('one_open_loan', 'loan_amount', __('This employee already has an open loan.'), true);
            }
        }

        $minMonths = MoneySettings::number($companyId, 'loan_min_service_months');
        if ($minMonths !== null && $minMonths > 0 && $employee->date_of_joining) {
            $joined = Carbon::parse($employee->date_of_joining)->startOfDay();
            $served = $joined->diffInMonths(($asOf ?? Carbon::now())->copy()->startOfDay(), false);
            if ($served < $minMonths) {
                $out[] = $this->v('min_service', 'loan_amount', __('A loan needs at least :n months of service.', ['n' => rtrim(rtrim(number_format($minMonths, 2, '.', ''), '0'), '.')]), true);
            }
        }

        return $out;
    }

    /** Number of instalments: whole amount in steps of the instalment, the last one is the remainder. Integer cents, no float drift. */
    public static function instalmentCount(float $amount, float $instalment): int
    {
        $cents = (int) round($amount * 100);
        $step = (int) round($instalment * 100);

        return $step > 0 && $cents > 0 ? intdiv($cents + $step - 1, $step) : 0;
    }

    /** @return array{code: string, field: string, message: string, overridable: bool} */
    private function v(string $code, string $field, string $message, bool $overridable): array
    {
        return ['code' => $code, 'field' => $field, 'message' => $message, 'overridable' => $overridable];
    }
}
