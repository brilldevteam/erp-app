<?php

namespace Workdo\HrAdvanced\Services\Money;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrLoan;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Models\HrPayrollItem;

/**
 * Hand-off of loan instalments to payroll through hra_payroll_items (kind loan_instalment, source_type loan_instalment, source_id = instalment id).
 * Payroll reads pending items up to the pay period end and marks them posted itself; this service never touches payroll tables.
 *
 * Which instalments have a pending item: every unpaid instalment due BEFORE the current month (arrears: a payroll run deducts them),
 * plus the next unpaid due month (current month or later, all instalments sharing that month). Nothing further ahead.
 * period_date = last day of the due month, so payroll for that month (or any later one) picks it up.
 *
 * Instalment status: scheduled (no item) -> posted (pending item) -> paid (payroll used the item, found by syncFromPayroll).
 * A payroll that is deleted frees its items (back to pending): the instalment goes back to posted and a closed loan reopens.
 */
class LoanPayrollService
{
    /** Creates, updates or cancels the pending items of ONE loan. Idempotent: running it twice changes nothing. */
    public function sync(HrLoan|int $loan, ?int $actorId = null): void
    {
        $loanId = $loan instanceof HrLoan ? $loan->id : $loan;
        DB::transaction(function () use ($loanId, $actorId) {
            $loan = HrLoan::lockForUpdate()->findOrFail($loanId);
            $instalments = HrLoanInstalment::where('loan_id', $loan->id)->whereIn('status', HrLoanInstalment::UNPAID)
                ->orderBy('due_month')->orderBy('sequence')->lockForUpdate()->get();

            $target = [];
            if ($loan->isOpen()) {
                $monthStart = Carbon::now()->startOfMonth()->toDateString();
                $next = null;
                foreach ($instalments as $instalment) {
                    $due = $instalment->due_month->format('Y-m-d');
                    if ($due < $monthStart) {
                        $target[$instalment->id] = true;
                    } elseif ($next === null) {
                        $next = $due;
                        $target[$instalment->id] = true;
                    } elseif ($due === $next) {
                        $target[$instalment->id] = true;
                    }
                }
            }

            $all = HrLoanInstalment::where('loan_id', $loan->id)->whereNotIn('status', ['skipped', 'cancelled'])->orderBy('due_month')->orderBy('sequence')->get(['id', 'kind']);
            $total = $all->count();
            $rank = $all->pluck('id')->flip();

            foreach ($instalments as $instalment) {
                $item = $instalment->payroll_item_id ? HrPayrollItem::forCompany((int) $loan->created_by)->lockForUpdate()->find($instalment->payroll_item_id) : null;
                if ($item && $item->status === 'posted') {
                    continue; // payroll already used it: syncFromPayroll turns the instalment to paid
                }
                $live = $item && $item->status === 'pending' ? $item : null;

                if (isset($target[$instalment->id])) {
                    $label = $instalment->kind === 'early_settlement'
                        ? __('Loan early settlement')
                        : __('Loan instalment :n/:total', ['n' => ($rank[$instalment->id] ?? 0) + 1, 'total' => $total]);
                    $attrs = [
                        'amount' => round((float) $instalment->amount, 2), 'label' => mb_substr($label, 0, 120),
                        'period_date' => $instalment->due_month->copy()->endOfMonth()->toDateString(),
                    ];
                    if ($live) {
                        $live->fill($attrs);
                        if ($live->isDirty()) {
                            $live->save();
                        }
                    } else {
                        $live = HrPayrollItem::createForCompany((int) $loan->created_by, $attrs + [
                            'employee_id' => $loan->employee_id, 'kind' => 'loan_instalment', 'quantity' => 1,
                            'source_type' => 'loan_instalment', 'source_id' => $instalment->id, 'status' => 'pending',
                        ], $actorId);
                    }
                    if ($instalment->status !== 'posted' || (int) $instalment->payroll_item_id !== (int) $live->id) {
                        $instalment->forceFill(['status' => 'posted', 'payroll_item_id' => $live->id])->save();
                    }
                } else {
                    if ($live) {
                        $live->update(['status' => 'cancelled']);
                    }
                    if ($instalment->status !== 'scheduled' || $instalment->payroll_item_id) {
                        $instalment->forceFill(['status' => 'scheduled', 'payroll_item_id' => null])->save();
                    }
                }
            }
        });
    }

    /** Cancels every pending item of a loan (loan written off, moved to settlement, cancelled, settled in cash). Posted items are never touched. */
    public function cancelPending(HrLoan|int $loan): int
    {
        $loanId = $loan instanceof HrLoan ? $loan->id : $loan;
        $count = 0;
        DB::transaction(function () use ($loanId, &$count) {
            $loan = HrLoan::lockForUpdate()->findOrFail($loanId);
            foreach (HrLoanInstalment::where('loan_id', $loan->id)->whereNotNull('payroll_item_id')->lockForUpdate()->get() as $instalment) {
                $item = HrPayrollItem::forCompany((int) $loan->created_by)->lockForUpdate()->find($instalment->payroll_item_id);
                if ($item && $item->status === 'pending') {
                    $item->update(['status' => 'cancelled']);
                    $count++;
                    if ($instalment->status === 'posted') {
                        $instalment->forceFill(['status' => 'scheduled', 'payroll_item_id' => null])->save();
                    }
                }
            }
        });

        return $count;
    }

    /**
     * Reconciles loans with what payroll did (Hrm payroll marks items posted by itself, and frees them when a payroll is deleted):
     *  - item posted      -> instalment paid (paid_at, event payroll_posted), balance recomputed, loan closed at zero
     *  - item back pending/cancelled -> instalment back to posted/scheduled (event payroll_reversed), a closed loan reopens
     * then (when $withItems) makes sure every open loan has the right pending items. Safe to call at any time and as often as needed.
     *
     * @return array{paid: int, reversed: int, loans_synced: int}
     */
    public function syncFromPayroll(int $companyId, bool $withItems = true): array
    {
        $paid = 0;
        $reversed = 0;
        $touched = [];

        // Instalments that point at an item (posted/paid ones are the only ones that can disagree with it).
        $rows = DB::table('hra_loan_instalments as i')->join('hra_loans as l', 'l.id', '=', 'i.loan_id')
            ->join('hra_payroll_items as p', 'p.id', '=', 'i.payroll_item_id')
            ->where('i.created_by', $companyId)->where('l.created_by', $companyId)->where('p.created_by', $companyId)
            ->whereIn('l.status', ['active', 'closed', 'settled_early', 'moved_to_settlement'])
            ->where(function ($q) {
                $q->where(fn ($w) => $w->where('i.status', 'posted')->where('p.status', 'posted'))
                    ->orWhere(fn ($w) => $w->where('i.status', 'paid')->where('p.status', '!=', 'posted'))
                    ->orWhere(fn ($w) => $w->where('i.status', 'posted')->where('p.status', 'cancelled'));
            })
            ->limit(2000)->get(['i.id']);

        foreach ($rows as $row) {
            DB::transaction(function () use ($row, $companyId, &$paid, &$reversed, &$touched) {
                $instalment = HrLoanInstalment::forCompany($companyId)->lockForUpdate()->find($row->id);
                $item = $instalment?->payroll_item_id ? HrPayrollItem::forCompany($companyId)->lockForUpdate()->find($instalment->payroll_item_id) : null;
                if (!$instalment || !$item) {
                    return;
                }
                $loan = HrLoan::forCompany($companyId)->find($instalment->loan_id);
                if (!$loan) {
                    return;
                }
                if ($item->status === 'posted' && $instalment->status === 'posted') {
                    $instalment->forceFill(['status' => 'paid', 'paid_at' => $item->posted_at ?? now()])->save();
                    LoanLedger::event($loan, 'payroll_posted', null, $instalment, (float) $instalment->amount, __('Deducted in payroll'));
                    $paid++;
                } elseif ($instalment->status === 'paid' && $item->status !== 'posted') {
                    $instalment->forceFill(['status' => $item->status === 'pending' ? 'posted' : 'scheduled', 'paid_at' => null, 'payroll_item_id' => $item->status === 'pending' ? $item->id : null])->save();
                    LoanLedger::event($loan, 'payroll_reversed', null, $instalment, (float) $instalment->amount, __('Payroll was reversed'));
                    $reversed++;
                } elseif ($instalment->status === 'posted' && $item->status === 'cancelled') {
                    $instalment->forceFill(['status' => 'scheduled', 'payroll_item_id' => null])->save();
                }
                $touched[$loan->id] = true;
            });
        }
        foreach (array_keys($touched) as $loanId) {
            LoanLedger::recompute((int) $loanId);
        }

        $synced = 0;
        if ($withItems) {
            // Open loans, plus the ones touched above (a reopened loan is open again after the recompute).
            $ids = HrLoan::forCompany($companyId)->open()->pluck('id')->all();
            foreach (array_unique(array_merge($ids, array_keys($touched))) as $loanId) {
                $this->sync((int) $loanId);
                $synced++;
            }
        }

        return ['paid' => $paid, 'reversed' => $reversed, 'loans_synced' => $synced];
    }

    /** Companies that have loans (for the daily command). @return int[] */
    public function companiesWithLoans(?int $only = null): array
    {
        return DB::table('hra_loans')->when($only, fn ($q) => $q->where('created_by', $only))->distinct()->pluck('created_by')->map(fn ($v) => (int) $v)->all();
    }
}
