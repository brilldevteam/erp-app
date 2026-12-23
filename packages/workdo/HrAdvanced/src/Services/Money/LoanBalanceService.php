<?php

namespace Workdo\HrAdvanced\Services\Money;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanInstalment;

/**
 * Read side of loans: what an employee owes now and the loans of the last two years. Used by the employee profile, the loan form lookup,
 * the approvers' view of the loan form and the dashboard. Every read first reconciles with payroll (so a payroll that just ran is counted).
 */
class LoanBalanceService
{
    public function __construct(private LoanPayrollService $payroll)
    {
    }

    /** Money still collected through payroll (active loans and unpaid early settlements). */
    public function openBalance(int $companyId, int $employeeId): float
    {
        $this->reconcile($companyId);

        return round((float) HrLoan::forCompany($companyId)->where('employee_id', $employeeId)->open()->sum('balance'), 2);
    }

    /** @return Collection<int, HrLoan> */
    public function openLoans(int $companyId, int $employeeId): Collection
    {
        $this->reconcile($companyId);

        return HrLoan::forCompany($companyId)->where('employee_id', $employeeId)->open()->orderBy('start_month')->orderBy('id')->get();
    }

    /**
     * @return array{open_balance: float, frozen_balance: float, outstanding_balance: float, open_loans_count: int,
     *               next_instalment: array{loan_id: int, due_month: string, amount: float}|null,
     *               last_two_years: array<int, array{loan_id: int, date: string|null, amount: float, balance: float, status: string}>,
     *               two_years_count: int, two_years_total: float}
     */
    public function forEmployee(int $companyId, int $employeeId, ?Carbon $asOf = null): array
    {
        $this->reconcile($companyId);
        $asOf = ($asOf ?? Carbon::now())->copy();
        $loans = HrLoan::forCompany($companyId)->where('employee_id', $employeeId)->where('status', '!=', 'cancelled')->orderByDesc('approved_on')->orderByDesc('id')->get();

        $open = $loans->filter(fn (HrLoan $l) => $l->isOpen());
        $frozen = $loans->where('status', 'moved_to_settlement');
        $next = null;
        if ($open->isNotEmpty()) {
            $row = HrLoanInstalment::forCompany($companyId)->whereIn('loan_id', $open->pluck('id'))->whereIn('status', HrLoanInstalment::UNPAID)
                ->orderBy('due_month')->orderBy('sequence')->first();
            $next = $row ? ['loan_id' => (int) $row->loan_id, 'due_month' => $row->due_month->format('Y-m-d'), 'amount' => round((float) $row->amount, 2)] : null;
        }

        $since = $asOf->copy()->subMonths(24)->toDateString();
        $recent = $loans->filter(fn (HrLoan $l) => ($l->approved_on?->format('Y-m-d') ?? $l->created_at->format('Y-m-d')) >= $since);

        return [
            'open_balance' => round((float) $open->sum('balance'), 2),
            'frozen_balance' => round((float) $frozen->sum('balance'), 2),
            'outstanding_balance' => round((float) $open->sum('balance') + (float) $frozen->sum('balance'), 2),
            'open_loans_count' => $open->count(),
            'next_instalment' => $next,
            'last_two_years' => $recent->map(fn (HrLoan $l) => [
                'loan_id' => (int) $l->id, 'date' => $l->approved_on?->format('Y-m-d') ?? $l->created_at->format('Y-m-d'),
                'amount' => round((float) $l->approved_amount, 2), 'balance' => round((float) $l->balance, 2), 'status' => $l->status,
            ])->values()->all(),
            'two_years_count' => $recent->count(),
            'two_years_total' => round((float) $recent->sum('approved_amount'), 2),
        ];
    }

    /** Never lets a reconcile problem break a read. */
    private function reconcile(int $companyId): void
    {
        try {
            $this->payroll->syncFromPayroll($companyId, false);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
