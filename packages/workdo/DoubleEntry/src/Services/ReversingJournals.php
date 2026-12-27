<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;

/**
 * Finance phase 2 D2d (PROVISIONAL): reversing manual journals (month-end accruals that undo themselves).
 *
 * A draft manual journal can carry a reversal date after its own date (by default day 1 of the next month). When it is
 * posted, its mirror is posted in the same transaction on the reversal date, linked by reversal_of_id; both months must
 * be open. It is its own path, not JournalReversal (which dates an open-period reversal today). A future-dated reversal
 * carries its own date, so reports up to the day before do not include it. Cancelling the pair posts two compensating
 * journals (the mirror of the original today, the mirror of the reversal on its date or today if that has passed), so
 * no journal is reversed twice and nothing is edited.
 */
class ReversingJournals
{
    public const ENABLED = 'reversing_journals_enabled';
    public const PERMISSION = 'manage-reversing-journals';
    public const REFERENCE = 'reversing_journal';
    public const CANCEL_REFERENCE = 'reversing_journal_cancel';

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company);
    }

    /** The reversal date to save on a draft: null when none was asked for. Refuses when not allowed or invalid. */
    public static function validatedDate(?string $reversesOn, string $journalDate): ?string
    {
        if ($reversesOn === null || $reversesOn === '') {
            return null;
        }
        $company = (int) creatorId();
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['reverses_on' => ProvisionalFeatures::allowed()
                ? __('Reversing journals are switched off.') : ProvisionalFeatures::lockedMessage()]);
        }
        if (!Auth::user()?->can(self::PERMISSION)) {
            throw ValidationException::withMessages(['reverses_on' => __('You may not create reversing journals.')]);
        }
        $date = CarbonImmutable::parse($reversesOn)->toDateString();
        if ($date <= CarbonImmutable::parse($journalDate)->toDateString()) {
            throw ValidationException::withMessages(['reverses_on' => __('The reversal date must be after the journal date.')]);
        }

        return $date;
    }

    /** Called inside the locked posting of a manual journal, after it is posted. Posts the reversal once. */
    public function postReversal(JournalEntry $entry): ?JournalEntry
    {
        if (!$entry->reverses_on) {
            return null;
        }
        $company = (int) $entry->created_by;
        if (!self::enabled($company)) {
            throw new \RuntimeException(__('Reversing journals are switched off. Remove the reversal date or switch them on.'));
        }
        if (JournalEntry::where('created_by', $company)->where('reversal_of_id', $entry->id)->exists()) {
            return null;
        }
        $date = CarbonImmutable::parse($entry->reverses_on)->toDateString();
        app(PeriodLock::class)->assertOpen($company, $entry->journal_date);
        app(PeriodLock::class)->assertOpen($company, $date);

        $reversal = $this->mirror($entry, $date, self::REFERENCE, __('Reversal of :number', ['number' => $entry->journal_number]), $entry->id);
        app(AuditTrail::class)->summary('journal_entry', $company, $entry->id, $entry->journal_number, 'reversing_posted', ['journal_id' => $entry->id, 'reversal_id' => $reversal->id, 'reverses_on' => $date]);

        return $reversal;
    }

    /** Cancels a posted pair with two compensating journals. */
    public function cancel(JournalEntry $entry, string $reason): void
    {
        $company = (int) $entry->created_by;
        if ($company !== (int) creatorId()) {
            abort(404);
        }
        if (!Auth::user()?->can(self::PERMISSION)) {
            abort(403);
        }
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['reason' => ProvisionalFeatures::allowed() ? __('Reversing journals are switched off.') : ProvisionalFeatures::lockedMessage()]);
        }
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Give a reason for cancelling the reversing journal.')]);
        }
        \Illuminate\Support\Facades\DB::transaction(function () use ($entry, $reason, $company) {
            $entry = JournalEntry::whereKey($entry->id)->lockForUpdate()->with('items')->firstOrFail();
            $reversal = JournalEntry::where('created_by', $company)->where('reversal_of_id', $entry->id)->where('reference_type', self::REFERENCE)->with('items')->first();
            if ($entry->status !== 'posted' || !$reversal || $entry->reversing_cancelled_at) {
                throw ValidationException::withMessages(['reason' => __('Only a posted reversing journal that is not cancelled can be cancelled.')]);
            }
            $today = now()->toDateString();
            $reversalDay = max($today, $reversal->journal_date->toDateString());
            app(PeriodLock::class)->assertOpen($company, $today);
            app(PeriodLock::class)->assertOpen($company, $reversalDay);
            $label = __('Cancelled reversing journal :number: :reason', ['number' => $entry->journal_number, 'reason' => trim($reason)]);
            $this->mirror($entry, $today, self::CANCEL_REFERENCE, $label, null);
            $this->mirror($reversal, $reversalDay, self::CANCEL_REFERENCE, $label, null);
            $entry->update(['reversing_cancelled_at' => now()]);
            app(AuditTrail::class)->summary('journal_entry', $company, $entry->id, $entry->journal_number, 'reversing_cancelled', ['journal_id' => $entry->id, 'reason' => trim($reason)]);
        });
    }

    private function mirror(JournalEntry $source, string $date, string $reference, string $description, ?int $reversalOf): JournalEntry
    {
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => $reference, 'reference_id' => $source->id, 'reversal_of_id' => $reversalOf,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $source->total_credit, 'total_credit' => $source->total_debit,
            'currency_code' => $source->currency_code, 'base_currency_code' => $source->base_currency_code, 'exchange_rate' => $source->exchange_rate,
            'foreign_amount' => $source->foreign_amount, 'base_amount' => $source->base_amount, 'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $source->created_by,
        ]);
        $journal->items()->createMany($source->items->map(fn ($item) => [
            'account_id' => $item->account_id, 'description' => $item->description, 'contact_id' => $item->contact_id,
            'cost_centre_id' => $item->cost_centre_id, 'project_id' => $item->project_id,
            'debit_amount' => $item->credit_amount, 'credit_amount' => $item->debit_amount, 'creator_id' => Auth::id(), 'created_by' => $source->created_by,
        ])->all());
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }
}
