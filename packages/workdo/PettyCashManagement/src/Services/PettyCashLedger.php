<?php

namespace Workdo\PettyCashManagement\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Collection;
use Workdo\PettyCashManagement\Models\PettyCash;
use Workdo\PettyCashManagement\Models\PettyCashCategory;
use Workdo\PettyCashManagement\Models\PettyCashExpense;

class PettyCashLedger
{
    /**
     * The fund spending is taken from: the newest by date. Funds created at the same moment (for example by
     * an import) made the previous created_at ordering pick an arbitrary one.
     */
    public static function currentFund(?int $tenantId = null): ?PettyCash
    {
        return PettyCash::where('created_by', $tenantId ?? creatorId())
            ->orderByDesc('date')
            ->orderByDesc('id')
            ->first();
    }

    public static function accountingActive(): bool
    {
        return class_exists(\Workdo\Account\Services\JournalService::class) && Module_is_active('Account');
    }

    /**
     * The bank account a fund top-up is paid from. Approval debits it, so with
     * accounting on it is required and must be one of this company's accounts.
     */
    public static function bankAccountRule(): array
    {
        if (!static::accountingActive()) {
            return ['nullable'];
        }

        return [
            'required',
            'integer',
            \Illuminate\Validation\Rule::exists('bank_accounts', 'id')->where(fn ($query) => $query->where('created_by', creatorId())),
        ];
    }

    public static function bankAccountMessages(): array
    {
        return [
            'bank_account_id.required' => __('Choose the bank account the petty cash money comes from.'),
            'bank_account_id.integer'  => __('Choose one of your bank accounts.'),
            'bank_account_id.exists'   => __('Choose one of your bank accounts.'),
        ];
    }

    /** An approval cannot post without an expense account on its category. */
    public static function missingAccountMessage(?PettyCashCategory $category): ?string
    {
        if (!self::accountingActive() || $category?->account_id) {
            return null;
        }

        return __('Set an expense account on the petty cash category :category before approving.', [
            'category' => $category?->name ?? '-',
        ]);
    }

    /**
     * Separation of duties on approval: staff cannot approve their own spending (the company owner can, as
     * the last approver), and nobody can approve more than was asked for.
     */
    public static function approvalProblem(?int $ownerUserId, float $requested, float $approved): ?string
    {
        $approver = \Illuminate\Support\Facades\Auth::user();
        if ($ownerUserId && $approver && (int) $ownerUserId === (int) $approver->id && $approver->type !== 'company') {
            return __('You cannot approve your own request. Ask another approver.');
        }
        if ($requested > 0 && round($approved, 2) > round($requested, 2)) {
            return __('The approved amount cannot be more than the requested amount (:amount).', ['amount' => number_format($requested, 2)]);
        }

        return null;
    }

    /**
     * Approved spending can only be undone when it has its own petty cash journal. Imported history
     * (Zoho / ledger import) sits in the original imported journals, so deleting it would change the fund
     * but not the books: correct those with a journal entry instead.
     */
    public static function cannotReverseMessage(Collection $expenses): ?string
    {
        if (!self::accountingActive()) {
            return null;
        }

        foreach ($expenses as $expense) {
            if (\Workdo\PettyCashManagement\Models\PettyCashCorrection::where('expense_id', $expense->id)->exists()) {
                return __('This spending was corrected in a closed month, so it cannot be deleted.');
            }
            $hasJournal = \Workdo\Account\Models\JournalEntry::where('reference_type', 'petty_cash_expense')
                ->where('reference_id', $expense->id)
                ->where('created_by', creatorId())
                ->exists();
            if (!$hasJournal) {
                return __('This spending comes from the imported history and has no petty cash journal. Correct it with a journal entry instead of deleting it.');
            }
        }

        return null;
    }

    /**
     * Undo approved spending when its request or reimbursement is deleted: remove the journal,
     * give the amount back to the fund and delete the expense row.
     */
    public static function reverse(Collection $expenses): void
    {
        foreach ($expenses as $expense) {
            /** @var PettyCashExpense $expense */
            if (self::accountingActive()) {
                app(\Workdo\Account\Services\JournalService::class)->deletePettyCashExpenseJournal($expense->id);
            }

            // Lock the fund rows before changing balances, so two reversals or a reversal and an approval cannot overwrite each other.
            if ($fund = $expense->pettycash_id ? PettyCash::whereKey($expense->pettycash_id)->lockForUpdate()->first() : null) {
                $amount = (float) $expense->amount;
                $fund->closing_balance += $amount;
                $fund->total_expense = max(0, (float) $fund->total_expense - $amount);
                app(AuditTrail::class)->record($fund, 'spending_returned', fn () => $fund->save());

                // Funds opened later started from this fund's old closing balance: carry the money forward,
                // so the current fund (the one spending comes from) gets it back too.
                PettyCash::where('created_by', $fund->created_by)
                    ->where(fn ($q) => $q->where('date', '>', $fund->date)
                        ->orWhere(fn ($q) => $q->where('date', $fund->date)->where('id', '>', $fund->id)))
                    ->lockForUpdate()
                    ->get()
                    ->each(function (PettyCash $later) use ($amount) {
                        $later->opening_balance += $amount;
                        $later->total_balance   += $amount;
                        $later->closing_balance += $amount;
                        app(AuditTrail::class)->record($later, 'spending_returned', fn () => $later->save());
                    });
            }

            app(AuditTrail::class)->record($expense, 'deleted', fn () => $expense->delete());
        }
    }
}
