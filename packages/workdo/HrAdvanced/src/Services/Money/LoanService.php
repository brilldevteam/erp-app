<?php

namespace Workdo\HrAdvanced\Services\Money;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrFormRequest;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanInstalment;

/**
 * The loan record. A loan is created when a loan form gets its final approval (FormPostingService, loan behaviour) with:
 *  - approved amount = the general manager's figure, else the HR manager's (as on the form),
 *  - monthly instalment (request field monthly_installment, never more than the approved amount) and start month
 *    (optional request field start_month, Y-m or Y-m-d; default = the month after the approval),
 *  - instalment count = ceil(approved / instalment), the last instalment is the remainder.
 * Creating is idempotent per form (unique form_request_id): a second call returns the loan that exists.
 *
 * Limits come from LoanPolicyService (company settings). At approval violations refuse the approval unless the approver holds
 * override-hra-loan-limits and gives a reason (stored on the loan's "created" event).
 */
class LoanService
{
    public function __construct(private LoanPolicyService $policy, private LoanPayrollService $payroll)
    {
    }

    // ------------------------------------------------------------ from the form

    /** Field errors for the loan request at submit time. @return array<string,string> request field => message */
    public function requestErrors(int $companyId, int $employeeId, array $request): array
    {
        $amount = (float) ($request['loan_amount'] ?? 0);
        $instalment = (float) ($request['monthly_installment'] ?? 0);
        if ($amount <= 0 && $instalment <= 0) {
            return []; // the required-field rules of the form report these
        }
        $errors = [];
        foreach ($this->policy->check($companyId, $employeeId, $amount, $instalment) as $violation) {
            $errors[$violation['field']] = isset($errors[$violation['field']]) ? $errors[$violation['field']] . ' ' . $violation['message'] : $violation['message'];
        }

        return $errors;
    }

    /**
     * Final approval of a loan form: creates the loan (once), its schedule and the first payroll items.
     *
     * @param array $payload override_reason? (text typed by the approver)
     * @throws ValidationException when the limits are violated and the approver may not (or did not) override
     */
    public function createFromForm(HrFormRequest $form, User $actor, array $payload = []): HrLoan
    {
        $companyId = (int) $form->created_by;

        return DB::transaction(function () use ($form, $actor, $payload, $companyId) {
            $existing = HrLoan::forCompany($companyId)->where('form_request_id', $form->id)->lockForUpdate()->first();
            if ($existing) {
                return $existing;
            }
            $data = $form->data ?? [];
            $request = $data['request'] ?? [];
            $approved = $this->approvedAmount($data);
            if ($approved === null || $approved <= 0) {
                throw ValidationException::withMessages(['form' => __('The approved loan amount is missing.')]);
            }
            $instalment = round(min((float) ($request['monthly_installment'] ?? 0), $approved), 2);
            $employee = Employee::where('created_by', $companyId)->findOrFail($form->employee_id);

            $violations = $this->policy->check($companyId, $employee, $approved, $instalment);
            $override = $this->overrideReason($violations, $actor, $payload);
            $start = $this->startMonth($request['start_month'] ?? null);

            try {
                $loan = $this->persist($companyId, $actor->id, [
                    'employee_id' => $employee->id, 'form_request_id' => $form->id, 'reason' => $request['loan_reason'] ?? null,
                    'requested_amount' => isset($request['loan_amount']) ? round((float) $request['loan_amount'], 2) : null,
                    'approver_notes' => $this->approverNotes($data), 'approved_on' => now()->toDateString(),
                    'consent_at' => !empty($request['consent']) ? ($form->submitted_at ?? now()) : null,
                ], $approved, $instalment, $start);
            } catch (UniqueConstraintViolationException) {
                return HrLoan::forCompany($companyId)->where('form_request_id', $form->id)->firstOrFail();
            }

            LoanLedger::event($loan, 'created', $actor->id, null, $approved, $override
                ? 'Limits overridden (' . implode(', ', array_column($violations, 'code')) . '): ' . $override
                : 'Created from loan form ' . $form->number);
            LoanLedger::audit($loan, ['created' => [null, number_format($approved, 2, '.', '') . ' / ' . number_format($instalment, 2, '.', '') . ' x ' . $loan->instalment_count]]);
            $this->payroll->sync($loan, $actor->id);

            return $loan->fresh();
        });
    }

    /**
     * Writes the loan and its schedule. Used by the form and by the import (which passes status/balance overrides in $attrs and its own schedule).
     *
     * @param array $attrs extra loan columns
     * @param array<int, array{sequence: int, due_month: string, amount: float, status?: string, skip_reason?: string, paid_at?: string}>|null $schedule null = build it
     */
    public function persist(int $companyId, ?int $actorId, array $attrs, float $approved, float $instalment, Carbon $start, ?array $schedule = null): HrLoan
    {
        $rows = $schedule ?? $this->buildSchedule($approved, $instalment, $start);
        $count = count(array_filter($rows, fn ($r) => !in_array($r['status'] ?? 'scheduled', ['skipped', 'cancelled'], true)));

        $loan = HrLoan::createForCompany($companyId, $attrs + [
            'approved_amount' => $approved, 'monthly_instalment' => $instalment, 'instalment_count' => $count,
            'start_month' => $start->copy()->startOfMonth()->toDateString(), 'status' => 'active', 'balance' => $approved,
        ], $actorId);
        foreach ($rows as $row) {
            HrLoanInstalment::createForCompany($companyId, [
                'loan_id' => $loan->id, 'sequence' => $row['sequence'], 'due_month' => $row['due_month'], 'amount' => $row['amount'],
                'status' => $row['status'] ?? 'scheduled', 'skip_reason' => $row['skip_reason'] ?? null, 'paid_at' => $row['paid_at'] ?? null,
            ], $actorId);
        }

        return LoanLedger::recompute($loan->id);
    }

    /**
     * Equal instalments, the last one is the remainder. Integer cents, so the rows always add up to the approved amount exactly.
     * @return array<int, array{sequence: int, due_month: string, amount: float}>
     */
    public function buildSchedule(float $approved, float $instalment, Carbon $start): array
    {
        $cents = (int) round($approved * 100);
        $step = (int) round($instalment * 100);
        $count = LoanPolicyService::instalmentCount($approved, $instalment);
        if ($step <= 0 || $cents <= 0 || $count <= 0) {
            throw ValidationException::withMessages(['monthly_installment' => __('The monthly instalment must be more than zero.')]);
        }
        if ($count > LoanPolicyService::TECHNICAL_MAX_INSTALMENTS) {
            throw ValidationException::withMessages(['monthly_installment' => __('The instalment is too small for this amount.')]);
        }
        $rows = [];
        $first = $start->copy()->startOfMonth();
        for ($i = 0; $i < $count; $i++) {
            $amountCents = $i === $count - 1 ? $cents - $step * ($count - 1) : $step;
            $rows[] = ['sequence' => $i + 1, 'due_month' => $first->copy()->addMonthsNoOverflow($i)->toDateString(), 'amount' => round($amountCents / 100, 2)];
        }

        return $rows;
    }

    private function approvedAmount(array $data): ?float
    {
        foreach (['gm', 'hr_manager'] as $section) {
            $value = $data[$section]['approved_amount'] ?? null;
            if ($value !== null && $value !== '' && is_numeric($value)) {
                return round((float) $value, 2);
            }
        }

        return null;
    }

    private function approverNotes(array $data): ?string
    {
        $notes = [];
        foreach (['hr_officer', 'accounts', 'hr_manager', 'gm'] as $section) {
            if (!empty($data[$section]['comments'])) {
                $notes[] = $section . ': ' . $data[$section]['comments'];
            }
        }

        return $notes ? mb_substr(implode("\n", $notes), 0, 4000) : null;
    }

    private function startMonth(mixed $value): Carbon
    {
        if (is_string($value) && preg_match('/^(\d{4})-(\d{2})(-\d{2})?$/', $value, $m) && checkdate((int) $m[2], 1, (int) $m[1])) {
            $month = Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();

            // A form never creates instalments in the past (they would be due at once, or never): an earlier month becomes this month.
            return $month->lt(Carbon::now()->startOfMonth()) ? Carbon::now()->startOfMonth() : $month;
        }

        return Carbon::now()->addMonthNoOverflow()->startOfMonth();
    }

    /**
     * Decides what the violations mean for this approver. Returns the override reason when the loan may go ahead despite them (null when
     * there is nothing to override), or throws.
     */
    private function overrideReason(array $violations, User $actor, array $payload): ?string
    {
        if (!$violations) {
            return null;
        }
        $messages = implode(' ', array_column($violations, 'message'));
        $hard = array_filter($violations, fn ($v) => !$v['overridable']);
        if ($hard) {
            throw ValidationException::withMessages(['form' => $messages]);
        }
        if (!$actor->can('override-hra-loan-limits')) {
            throw ValidationException::withMessages(['form' => $messages . ' ' . __('Only a user who may override loan limits can approve this loan.')]);
        }
        $reason = trim((string) ($payload['override_reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['override_reason' => $messages . ' ' . __('Give a reason to override the loan limits.')]);
        }

        return mb_substr($reason, 0, 2000);
    }

    // ------------------------------------------------------------ for the exit settlement

    /** Money the employee still owes through loans that collect via payroll (active loans, and early settlements not paid yet). */
    public function openBalance(int $companyId, int $employeeId): float
    {
        return app(LoanBalanceService::class)->openBalance($companyId, $employeeId);
    }

    /** @return Collection<int, HrLoan> */
    public function openLoans(int $companyId, int $employeeId): Collection
    {
        return app(LoanBalanceService::class)->openLoans($companyId, $employeeId);
    }

    /**
     * The balance is recovered by the final settlement: pending payroll items are cancelled and the balance is frozen.
     * Idempotent for the same settlement; refuses a loan that is already in another settlement or no longer open.
     */
    public function markMovedToSettlement(HrLoan $loan, ?int $settlementId, ?User $actor = null, ?string $reason = null): HrLoan
    {
        return DB::transaction(function () use ($loan, $settlementId, $actor, $reason) {
            $this->payroll->syncFromPayroll((int) $loan->created_by, false);
            $loan = HrLoan::forCompany((int) $loan->created_by)->lockForUpdate()->findOrFail($loan->id);
            if ($loan->status === 'moved_to_settlement') {
                if ((int) $loan->settlement_id === (int) $settlementId) {
                    return $loan;
                }
                throw ValidationException::withMessages(['loan' => __('This loan is already part of another settlement.')]);
            }
            if (!$loan->isOpen()) {
                throw ValidationException::withMessages(['loan' => __('This loan is not open.')]);
            }
            $this->payroll->cancelPending($loan);
            $loan->forceFill(['status' => 'moved_to_settlement', 'settlement_id' => $settlementId ?: null, 'closed_at' => null])->save();
            LoanLedger::event($loan, 'moved_to_settlement', $actor?->id, null, (float) $loan->balance, $reason ?? 'Balance recovered through the final settlement' . ($settlementId ? ' #' . $settlementId : ''));
            LoanLedger::audit($loan, ['status' => ['active', 'moved_to_settlement']]);

            return LoanLedger::recompute($loan->id);
        });
    }

    /** The settlement was cancelled: the loan collects through payroll again. */
    public function restoreFromSettlement(HrLoan $loan, ?User $actor = null, ?string $reason = null): HrLoan
    {
        return DB::transaction(function () use ($loan, $actor, $reason) {
            $loan = HrLoan::forCompany((int) $loan->created_by)->lockForUpdate()->findOrFail($loan->id);
            if ($loan->status !== 'moved_to_settlement') {
                return $loan;
            }
            $loan->forceFill(['status' => 'active', 'settlement_id' => null])->save();
            LoanLedger::event($loan, 'restored', $actor?->id, null, (float) $loan->balance, $reason ?? 'Settlement cancelled');
            LoanLedger::audit($loan, ['status' => ['moved_to_settlement', 'active']]);
            $loan = LoanLedger::recompute($loan->id);
            $this->payroll->sync($loan, $actor?->id);

            return $loan->fresh();
        });
    }

    /** The settlement was paid and recovered the balance: the remaining instalments are settled and the loan closes. */
    public function closeFromSettlement(HrLoan $loan, int $settlementId, ?User $actor = null, ?string $reason = null): HrLoan
    {
        return DB::transaction(function () use ($loan, $settlementId, $actor, $reason) {
            $loan = HrLoan::forCompany((int) $loan->created_by)->lockForUpdate()->findOrFail($loan->id);
            if ($loan->status === 'closed' && (int) $loan->settlement_id === $settlementId) {
                return $loan;
            }
            if (!in_array($loan->status, ['moved_to_settlement', 'active'], true) || ($loan->status === 'moved_to_settlement' && (int) $loan->settlement_id !== $settlementId)) {
                throw ValidationException::withMessages(['loan' => __('This loan is not part of this settlement.')]);
            }
            $this->payroll->cancelPending($loan);
            $left = round((float) HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->sum('amount'), 2);
            HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->update(['status' => 'settled', 'payroll_item_id' => null, 'updated_at' => now()]);
            $loan->forceFill(['status' => 'closed', 'settlement_id' => $settlementId, 'closed_at' => now()])->save();
            LoanLedger::event($loan, 'settlement_closed', $actor?->id, null, $left, $reason ?? 'Recovered through settlement #' . $settlementId);
            LoanLedger::audit($loan, ['status' => ['moved_to_settlement', 'closed']]);

            return LoanLedger::recompute($loan->id);
        });
    }
}
