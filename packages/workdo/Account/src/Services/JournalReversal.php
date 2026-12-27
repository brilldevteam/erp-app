<?php

namespace Workdo\Account\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\JournalEntry;

/**
 * The opposite of a posted journal: the same accounts, contacts, rate and amounts with debit and credit exchanged.
 *
 * Open month: both journals get the status reversed, so neither counts. The caller gives the original its status.
 * Closed month: the original stays as it is, and the reversal is posted in an open month.
 */
class JournalReversal
{
    /** Journals of imported Zoho documents: reversing one alone would leave its document as it is. */
    private const ZOHO_DOCUMENT = '/^Zoho (Invoice|Bill|Credit Note|Vendor Credit|Customer Payment|Vendor Payment|Expense)\b/i';

    public function __construct(private PeriodLock $lock)
    {
    }

    public static function belongsToZohoDocument(JournalEntry $journal): bool
    {
        return (bool) preg_match(self::ZOHO_DOCUMENT, (string) $journal->reference_type);
    }

    /**
     * Call it inside the transaction of the correction.
     *
     * @param array $values reference_type, reference_id and description of the reversal
     * @param bool $keepClosed the caller can correct a closed month; otherwise such a journal is refused
     * @param ?string $date the day of the reversal of a closed month, today when empty
     */
    public function reverse(JournalEntry $journal, array $values, bool $keepClosed = false, ?string $date = null): JournalEntry
    {
        $original = JournalEntry::whereKey($journal->id)->lockForUpdate()->with('items')->first();
        if (!$original || $original->status !== 'posted') {
            throw new \RuntimeException(__('Only posted journals can be reversed.'));
        }
        if ($original->reversal_of_id) {
            throw new \RuntimeException(__('This journal is a reversal itself. Record a new journal instead.'));
        }
        if ($number = JournalEntry::where('reversal_of_id', $original->id)->value('journal_number')) {
            throw new \RuntimeException(__('This journal is already reversed by :number.', ['number' => $number]));
        }

        $closed = $this->lock->isClosed((int) $original->created_by, $original->journal_date);
        if ($closed && !$keepClosed) {
            $this->lock->assertOpen((int) $original->created_by, $original->journal_date, true);
        }
        $day = $closed && $date ? CarbonImmutable::parse($date)->toDateString() : now()->toDateString();
        if ($closed && ($day > now()->toDateString() || $day < $original->journal_date->toDateString())) {
            throw new \RuntimeException(__('Choose a date from the date of the journal up to today.'));
        }

        return DB::transaction(function () use ($original, $values, $closed, $day) {
            $reversal = JournalEntry::create($values + [
                'journal_date' => $day,
                'entry_type' => $original->entry_type,
                'reversal_of_id' => $original->id,
                'total_debit' => $original->total_credit,
                'total_credit' => $original->total_debit,
                'currency_code' => $original->currency_code,
                'base_currency_code' => $original->base_currency_code,
                'exchange_rate' => $original->exchange_rate,
                'foreign_amount' => $original->foreign_amount,
                'base_amount' => $original->base_amount,
                'status' => $closed ? 'posted' : 'reversed',
                'creator_id' => Auth::id(),
                'created_by' => $original->created_by,
            ]);
            $reversal->items()->createMany($original->items->map(fn ($item) => [
                'account_id' => $item->account_id,
                'cost_centre_id' => $item->cost_centre_id,
                'project_id' => $item->project_id,
                'counterparty_company_id' => $item->counterparty_company_id ?? null,
                'contact_id' => $item->contact_id,
                'description' => 'Reversal: '.$item->description,
                'debit_amount' => $item->credit_amount,
                'credit_amount' => $item->debit_amount,
                'creator_id' => Auth::id(),
                'created_by' => $original->created_by,
            ])->all());

            return $reversal;
        });
    }
}
