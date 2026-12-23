<?php

namespace Workdo\HrAdvanced\Services\Money;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Models\HrPayrollItem;

/**
 * Changes to a running loan. Every adjustment: needs a permission (checked here as well as in the controller), needs a reason,
 * runs in one transaction with the loan row locked, is written to the loan's event log AND the HR audit log with the actor.
 *
 *  skip        manage-hra-loans              the instalment is not deducted; a new instalment is added at the end (the schedule grows)
 *  reschedule  manage-hra-loans              the instalment moves to another month (not before the current month)
 *  earlySettle manage-hra-loans              via payroll: ONE pending item for the whole balance; via cash: needs approve-hra-loan-adjustments
 *                                            and a reference (closes at once, no payroll deduction)
 *  writeOff    approve-hra-loan-adjustments  the balance is written off
 *  cancel      approve-hra-loan-adjustments  a loan nothing was deducted for (entered by mistake) is cancelled
 *  moveToSettlement approve-hra-loan-adjustments  the balance goes to the final settlement (frozen, payroll stops)
 * A payroll item that payroll already used (posted) is never changed: reverse the payroll first.
 */
class LoanAdjustmentService
{
    public function __construct(private LoanPayrollService $payroll, private LoanService $loans)
    {
    }

    public function skip(int $companyId, User $actor, int $loanId, int $instalmentId, string $reason): HrLoan
    {
        $this->authorize($actor, 'manage-hra-loans');
        $reason = $this->reason($reason);

        return $this->run($companyId, $loanId, function (HrLoan $loan) use ($companyId, $actor, $instalmentId, $reason) {
            $instalment = $this->unpaidInstalment($companyId, $loan, $instalmentId);
            $this->cancelItemOf($companyId, $instalment);
            $instalment->forceFill(['status' => 'skipped', 'skip_reason' => mb_substr($reason, 0, 255), 'payroll_item_id' => null])->save();

            // The schedule grows: the skipped amount is collected after the last instalment.
            $last = HrLoanInstalment::where('loan_id', $loan->id)->whereNotIn('status', ['cancelled', 'skipped'])->orderByDesc('due_month')->orderByDesc('sequence')->first();
            $due = ($last ? $last->due_month->copy() : $instalment->due_month->copy())->startOfMonth()->addMonthNoOverflow();
            $new = HrLoanInstalment::createForCompany($companyId, [
                'loan_id' => $loan->id, 'sequence' => (int) HrLoanInstalment::where('loan_id', $loan->id)->max('sequence') + 1,
                'due_month' => $due->toDateString(), 'amount' => $instalment->amount, 'status' => 'scheduled',
            ], $actor->id);
            LoanLedger::event($loan, 'skip', $actor->id, $instalment, (float) $instalment->amount, $reason . ' (moved to ' . $due->format('Y-m') . ', instalment ' . $new->sequence . ')');
            LoanLedger::audit($loan, ['instalment_' . $instalment->sequence => ['scheduled', 'skipped'], 'instalment_added' => [null, $due->format('Y-m')]]);
        });
    }

    public function reschedule(int $companyId, User $actor, int $loanId, int $instalmentId, string $newMonth, string $reason): HrLoan
    {
        $this->authorize($actor, 'manage-hra-loans');
        $reason = $this->reason($reason);
        $month = $this->month($newMonth, 'due_month');

        return $this->run($companyId, $loanId, function (HrLoan $loan) use ($companyId, $actor, $instalmentId, $month, $reason) {
            $instalment = $this->unpaidInstalment($companyId, $loan, $instalmentId);
            if ($month->lt(Carbon::now()->startOfMonth())) {
                throw ValidationException::withMessages(['due_month' => __('Choose the current month or a later month.')]);
            }
            $old = $instalment->due_month->format('Y-m');
            if ($old === $month->format('Y-m')) {
                throw ValidationException::withMessages(['due_month' => __('The instalment is already due in this month.')]);
            }
            $instalment->forceFill(['due_month' => $month->toDateString()])->save();
            LoanLedger::event($loan, 'reschedule', $actor->id, $instalment, (float) $instalment->amount, $reason . ' (' . $old . ' to ' . $month->format('Y-m') . ')');
            LoanLedger::audit($loan, ['instalment_' . $instalment->sequence . '_month' => [$old, $month->format('Y-m')]]);
        });
    }

    /** @param string $via payroll | cash (cash needs a reference: receipt or transfer number) */
    public function earlySettle(int $companyId, User $actor, int $loanId, string $reason, string $via = 'payroll', ?string $reference = null): HrLoan
    {
        $this->authorize($actor, 'manage-hra-loans');
        $reason = $this->reason($reason);
        if (!in_array($via, ['payroll', 'cash'], true)) {
            throw ValidationException::withMessages(['via' => __('Choose payroll or cash.')]);
        }
        if ($via === 'cash') {
            // Closing a loan without a payroll deduction is a financial decision, as a write-off is.
            $this->authorize($actor, 'approve-hra-loan-adjustments');
        }
        $reference = $reference !== null ? trim($reference) : null;
        if ($via === 'cash' && ($reference === null || $reference === '')) {
            throw ValidationException::withMessages(['reference' => __('Enter the receipt or transfer reference of the cash payment.')]);
        }

        return $this->run($companyId, $loanId, function (HrLoan $loan) use ($companyId, $actor, $reason, $via, $reference) {
            $this->assertOpen($loan);
            $unpaid = HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->orderBy('due_month')->orderBy('sequence')->lockForUpdate()->get();
            $balance = round((float) $unpaid->sum('amount'), 2);
            if ($unpaid->isEmpty() || $balance <= 0) {
                throw ValidationException::withMessages(['loan' => __('Nothing is left to settle.')]);
            }
            foreach ($unpaid as $instalment) {
                $this->cancelItemOf($companyId, $instalment);
            }
            if ($via === 'cash') {
                HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->update(['status' => 'settled', 'payroll_item_id' => null, 'updated_at' => now()]);
                $note = 'Paid in cash, reference ' . $reference;
            } else {
                HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->update(['status' => 'cancelled', 'payroll_item_id' => null, 'updated_at' => now()]);
                HrLoanInstalment::createForCompany($companyId, [
                    'loan_id' => $loan->id, 'sequence' => (int) HrLoanInstalment::where('loan_id', $loan->id)->max('sequence') + 1,
                    'due_month' => Carbon::now()->startOfMonth()->toDateString(), 'amount' => $balance, 'kind' => 'early_settlement', 'status' => 'scheduled',
                ], $actor->id);
                $note = 'To be deducted in payroll in one amount';
            }
            $loan->forceFill(['status' => 'settled_early'])->save();
            LoanLedger::event($loan, 'early_settle', $actor->id, null, $balance, $reason . ' (' . $note . ')');
            LoanLedger::audit($loan, ['status' => ['active', 'settled_early'], 'early_settlement' => [null, number_format($balance, 2, '.', '') . ' via ' . $via]]);
        });
    }

    public function writeOff(int $companyId, User $actor, int $loanId, string $reason): HrLoan
    {
        $this->authorize($actor, 'approve-hra-loan-adjustments');
        $reason = $this->reason($reason);

        return $this->run($companyId, $loanId, function (HrLoan $loan) use ($companyId, $actor, $reason) {
            $this->assertOpen($loan);
            $unpaid = HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->lockForUpdate()->get();
            $amount = round((float) $unpaid->sum('amount'), 2);
            if ($amount <= 0) {
                throw ValidationException::withMessages(['loan' => __('Nothing is left to write off.')]);
            }
            foreach ($unpaid as $instalment) {
                $this->cancelItemOf($companyId, $instalment);
            }
            HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->update(['status' => 'written_off', 'payroll_item_id' => null, 'updated_at' => now()]);
            $loan->forceFill(['status' => 'written_off', 'closed_at' => now()])->save();
            LoanLedger::event($loan, 'write_off', $actor->id, null, $amount, $reason);
            LoanLedger::audit($loan, ['status' => ['active', 'written_off'], 'written_off_amount' => [null, number_format($amount, 2, '.', '')]]);
        });
    }

    /** A loan that nothing was deducted for (wrong entry). Refused as soon as one instalment was paid. */
    public function cancel(int $companyId, User $actor, int $loanId, string $reason): HrLoan
    {
        $this->authorize($actor, 'approve-hra-loan-adjustments');
        $reason = $this->reason($reason);

        return $this->run($companyId, $loanId, function (HrLoan $loan) use ($companyId, $actor, $reason) {
            if (!in_array($loan->status, ['active'], true)) {
                throw ValidationException::withMessages(['loan' => __('This loan cannot be cancelled.')]);
            }
            if (HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', ['paid', 'written_off', 'settled'])->exists()) {
                throw ValidationException::withMessages(['loan' => __('Instalments were already deducted: write the balance off or settle it instead.')]);
            }
            foreach (HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)->lockForUpdate()->get() as $instalment) {
                $this->cancelItemOf($companyId, $instalment);
            }
            HrLoanInstalment::where('loan_id', $loan->id)->whereNotIn('status', ['cancelled'])->update(['status' => 'cancelled', 'payroll_item_id' => null, 'updated_at' => now()]);
            $loan->forceFill(['status' => 'cancelled', 'closed_at' => now()])->save();
            LoanLedger::event($loan, 'cancelled', $actor->id, null, (float) $loan->approved_amount, $reason);
            LoanLedger::audit($loan, ['status' => ['active', 'cancelled']]);
        });
    }

    public function moveToSettlement(int $companyId, User $actor, int $loanId, string $reason, ?int $settlementId = null): HrLoan
    {
        $this->authorize($actor, 'approve-hra-loan-adjustments');
        $reason = $this->reason($reason);
        $loan = HrLoan::forCompany($companyId)->findOrFail($loanId);

        // The settlement is created by the exit part; a loan moved by hand carries 0 until it is attached.
        return $this->loans->markMovedToSettlement($loan, $settlementId, $actor, $reason);
    }

    // ------------------------------------------------------------ internals

    /** Runs $change in a transaction on the locked loan, then recomputes the balance and refreshes the payroll items. */
    private function run(int $companyId, int $loanId, callable $change): HrLoan
    {
        // Reconcile first: an instalment payroll just used must count as paid before we decide anything.
        $this->payroll->syncFromPayroll($companyId, false);

        return DB::transaction(function () use ($companyId, $loanId, $change) {
            $loan = HrLoan::forCompany($companyId)->lockForUpdate()->findOrFail($loanId);
            $change($loan);
            $loan = LoanLedger::recompute($loan->id);
            $this->payroll->sync($loan);

            return $loan->fresh();
        });
    }

    private function assertOpen(HrLoan $loan): void
    {
        if (!$loan->isOpen()) {
            throw ValidationException::withMessages(['loan' => __('This loan is not open.')]);
        }
    }

    private function unpaidInstalment(int $companyId, HrLoan $loan, int $instalmentId): HrLoanInstalment
    {
        $this->assertOpen($loan);
        $instalment = HrLoanInstalment::forCompany($companyId)->where('loan_id', $loan->id)->lockForUpdate()->find($instalmentId);
        if (!$instalment) {
            abort(404);
        }
        if (!in_array($instalment->status, HrLoanInstalment::UNPAID, true)) {
            throw ValidationException::withMessages(['instalment' => __('Only an instalment that was not deducted yet can be changed.')]);
        }
        $this->assertItemNotPosted($companyId, $instalment);

        return $instalment;
    }

    private function assertItemNotPosted(int $companyId, HrLoanInstalment $instalment): void
    {
        $item = $instalment->payroll_item_id ? HrPayrollItem::forCompany($companyId)->lockForUpdate()->find($instalment->payroll_item_id) : null;
        if ($item && $item->status === 'posted') {
            throw ValidationException::withMessages(['instalment' => __('Payroll already deducted this instalment. Reverse the payroll first.')]);
        }
    }

    /** Cancels the pending payroll item of an instalment (a posted one is refused). */
    private function cancelItemOf(int $companyId, HrLoanInstalment $instalment): void
    {
        $this->assertItemNotPosted($companyId, $instalment);
        if ($instalment->payroll_item_id) {
            HrPayrollItem::forCompany($companyId)->where('id', $instalment->payroll_item_id)->where('status', 'pending')->update(['status' => 'cancelled', 'is_active' => null]);
        }
    }

    private function authorize(User $actor, string $permission): void
    {
        if (!$actor->can($permission)) {
            throw new AuthorizationException(__('Permission denied'));
        }
    }

    private function reason(string $reason): string
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }

        return mb_substr($reason, 0, 2000);
    }

    private function month(string $value, string $field): Carbon
    {
        if (!preg_match('/^(\d{4})-(\d{2})(-\d{2})?$/', $value, $m) || !checkdate((int) $m[2], 1, (int) $m[1])) {
            throw ValidationException::withMessages([$field => __('Enter a month like 2027-03.')]);
        }

        return Carbon::create((int) $m[1], (int) $m[2], 1)->startOfMonth();
    }
}
