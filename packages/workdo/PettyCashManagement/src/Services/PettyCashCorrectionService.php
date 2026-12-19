<?php

namespace Workdo\PettyCashManagement\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalReversal;
use Workdo\Account\Services\JournalService;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCorrection;
use Workdo\PettyCashManagement\Models\PettyCashExpense;

/**
 * Approved spending of a closed month cannot be deleted, because its journal is in that month. It is corrected instead:
 * the spending and its journal stay, the opposite journal is posted in an open month, and the money goes back to the
 * fund of that day (and to the funds opened after it). The fund shows it as a correction, not as negative spending.
 */
class PettyCashCorrectionService
{
    public function __construct(private readonly AuditTrail $audit)
    {
    }

    public function correct(PettyCashExpense $expense, string $reason, ?string $date = null): PettyCashCorrection
    {
        $day = $date ?: now()->toDateString();

        return $this->audit->record($expense, 'corrected', function () use ($expense, $reason, $day) {
            $expense = PettyCashExpense::whereKey($expense->id)->lockForUpdate()->firstOrFail();
            if ((int) $expense->created_by !== (int) creatorId()) {
                throw new \RuntimeException(__('Permission denied'));
            }
            if ($expense->correction()->exists()) {
                throw new \RuntimeException(__('This spending is already corrected.'));
            }
            if ((string) $expense->status !== '1') {
                throw new \RuntimeException(__('Only approved spending can be corrected.'));
            }
            if (!PettyCashLedger::accountingActive()) {
                throw new \RuntimeException(__('The month of this spending is open. Delete its request or reimbursement instead.'));
            }
            $journal = JournalEntry::where('created_by', $expense->created_by)->where('reference_type', 'petty_cash_expense')
                ->where('reference_id', $expense->id)->where('status', 'posted')->orderBy('id')->lockForUpdate()->first();
            if (!$journal) {
                throw new \RuntimeException(__('This spending comes from the imported history and has no petty cash journal. Correct it with a journal entry instead of deleting it.'));
            }

            $reversal = app(JournalReversal::class)->reverse($journal, [
                'reference_type' => 'petty_cash_correction',
                'reference_id' => $expense->id,
                'description' => "Correction of petty cash spending {$journal->journal_number}: {$reason}",
            ], keepClosed: true, date: $day);
            if ($reversal->status !== 'posted') {
                throw new \RuntimeException(__('The month of this spending is open. Delete its request or reimbursement instead.'));
            }
            app(JournalService::class)->updateAccountBalances($reversal);

            $fund = $this->returnMoney($expense, (float) $expense->amount, $reversal->journal_date->toDateString());

            return $this->audit->created(fn () => PettyCashCorrection::create([
                'expense_id' => $expense->id,
                'pettycash_id' => $fund->id,
                'amount' => $expense->amount,
                'correction_date' => $reversal->journal_date->toDateString(),
                'reason' => $reason,
                'journal_entry_id' => $reversal->id,
                'user_id' => Auth::id(),
                'created_by' => $expense->created_by,
            ]));
        });
    }

    /**
     * The fund of the correction day gets the money as a correction; funds opened after it started from its old
     * closing balance, so they get it too, as PettyCashLedger::reverse does. Older funds keep their figures.
     */
    private function returnMoney(PettyCashExpense $expense, float $amount, string $day): PettyCash
    {
        $fund = PettyCash::where('created_by', $expense->created_by)->whereDate('date', '<=', $day)
            ->orderByDesc('date')->orderByDesc('id')->lockForUpdate()->first()
            ?? PettyCash::whereKey($expense->pettycash_id)->lockForUpdate()->firstOrFail();

        $fund->corrected_amount = round((float) $fund->corrected_amount + $amount, 2);
        $fund->total_balance = round((float) $fund->total_balance + $amount, 2);
        $fund->closing_balance = round((float) $fund->closing_balance + $amount, 2);
        $this->audit->record($fund, 'spending_corrected', fn () => $fund->save());

        PettyCash::where('created_by', $fund->created_by)
            ->where(fn ($q) => $q->where('date', '>', $fund->date)
                ->orWhere(fn ($q) => $q->where('date', $fund->date)->where('id', '>', $fund->id)))
            ->orderBy('date')->orderBy('id')->lockForUpdate()->get()
            ->each(function (PettyCash $later) use ($amount) {
                $later->opening_balance = round((float) $later->opening_balance + $amount, 2);
                $later->total_balance = round((float) $later->total_balance + $amount, 2);
                $later->closing_balance = round((float) $later->closing_balance + $amount, 2);
                $this->audit->record($later, 'spending_returned', fn () => $later->save());
            });

        return $fund;
    }
}
