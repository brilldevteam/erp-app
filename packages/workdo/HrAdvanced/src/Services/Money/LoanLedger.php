<?php

namespace Workdo\HrAdvanced\Services\Money;

use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanEvent;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Services\AuditLogger;

/**
 * The two things every loan service shares: the cached balance (and the status that follows from it) and the append-only event log.
 * Kept apart so LoanService, LoanPayrollService and LoanAdjustmentService do not depend on each other.
 */
class LoanLedger
{
    /**
     * Recomputes balance = approved - (paid + written off + settled instalments) under a row lock and moves the status that follows
     * from it: active -> closed at zero, closed -> active again when a payment is reversed. An early settlement keeps its status
     * (closed_at is set at zero). Written-off, moved-to-settlement and cancelled loans keep their status.
     */
    public static function recompute(int $loanId): HrLoan
    {
        return DB::transaction(function () use ($loanId) {
            $loan = HrLoan::lockForUpdate()->findOrFail($loanId);
            $removed = round((float) HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::REDUCES_BALANCE)->sum('amount'), 2);
            $balance = max(0.0, round((float) $loan->approved_amount - $removed, 2));
            $attrs = ['balance' => $balance];

            if ($loan->status === 'active' && $balance <= 0) {
                $attrs += ['status' => 'closed', 'closed_at' => now()];
            } elseif ($loan->status === 'closed' && $balance > 0) {
                $attrs += ['status' => 'active', 'closed_at' => null];
            } elseif ($loan->status === 'settled_early') {
                $attrs += ['closed_at' => $balance <= 0 ? ($loan->closed_at ?? now()) : null];
            }
            $loan->forceFill($attrs)->save();

            return $loan;
        });
    }

    public static function event(HrLoan $loan, string $action, ?int $actorId = null, ?HrLoanInstalment $instalment = null, ?float $amount = null, ?string $reason = null): HrLoanEvent
    {
        $http = !app()->runningInConsole();

        return HrLoanEvent::createForCompany((int) $loan->created_by, [
            'loan_id' => $loan->id,
            'instalment_id' => $instalment?->id,
            'action' => $action,
            'amount' => $amount !== null ? round($amount, 2) : null,
            'reason' => $reason !== null ? mb_substr($reason, 0, 2000) : null,
            'actor_user_id' => $actorId,
            'ip' => $http ? mb_substr((string) request()->ip(), 0, 45) : null,
        ], $actorId);
    }

    /** Field changes of a loan in the HR audit log (who, when, old, new, ip). */
    public static function audit(HrLoan $loan, array $changes): void
    {
        AuditLogger::record('hra_loan', (int) $loan->id, (int) $loan->created_by, (int) $loan->employee_id, $changes);
    }
}
