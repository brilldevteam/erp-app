<?php

namespace Workdo\Account\Services;

use App\Services\Audit\AuditTrail;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Exceptions\PeriodClosedException;
use Workdo\Account\Models\AccountType;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;

/**
 * Closed months: nothing may change their figures in the books. A posting keeps a shared lock on the row of its company
 * until its transaction ends; closing and opening take the row for themselves first and lock nothing else. So a closing
 * waits for the postings that have started, and the postings after it see the closed month.
 */
class PeriodLock
{
    private const TABLE = 'accounting_period_locks';

    /** The last closed day of a company, or null when nothing is closed. */
    public function closedThrough(int $companyId): ?string
    {
        return $this->date(DB::table(self::TABLE)->where('company_id', $companyId)->value('closed_through'));
    }

    /**
     * Throws when $date is in a closed month. Call it inside the transaction of the posting, otherwise a closing at the
     * same moment is not held back. $existing: something already in the books would change, so another date is no help.
     */
    public function assertOpen(int $companyId, mixed $date, bool $existing = false): void
    {
        $date = CarbonImmutable::parse($date)->startOfDay();
        $closedThrough = $this->lockedForPosting($companyId);
        if ($closedThrough === null || $date->toDateString() > $closedThrough) {
            return;
        }

        $month = $date->locale(app()->getLocale())->translatedFormat('F Y');
        throw new PeriodClosedException($existing
            ? __(':month is closed, so this cannot be changed. Ask the owner to open the month again.', ['month' => $month])
            : __(':month is closed. Choose a date in an open month, or ask the owner to open it again.', ['month' => $month]));
    }

    /** Whether $date is in a closed month. The answer holds until the transaction ends. */
    public function isClosed(int $companyId, mixed $date): bool
    {
        $closedThrough = $this->lockedForPosting($companyId);

        return $closedThrough !== null && CarbonImmutable::parse($date)->toDateString() <= $closedThrough;
    }

    /** Before a journal is saved or deleted. Only a posted journal counts in the books: drafts and reversed ones pass. */
    public function checkJournal(JournalEntry $journal, bool $deleting = false): void
    {
        if ($journal->exists && $journal->getOriginal('status') === 'posted') {
            $this->assertOpen((int) $journal->getOriginal('created_by'), $journal->getOriginal('journal_date'), true);
            // D4c: module locks (provisional, no effect while switched off).
            app(ModuleLock::class)->assertOpen((int) $journal->getOriginal('created_by'), ModuleLock::modulesFor($journal->getOriginal('reference_type')), $journal->getOriginal('journal_date'), true);
        }
        if (!$deleting && $journal->status === 'posted') {
            $this->assertOpen((int) $journal->created_by, $journal->journal_date);
            app(ModuleLock::class)->assertOpen((int) $journal->created_by, ModuleLock::modulesFor($journal->reference_type), $journal->journal_date);
        }
    }

    /** Before a journal line is saved or deleted: the journal it is in, and the one it was in. */
    public function checkLine(JournalEntryItem $line): void
    {
        $this->checkLinesOf(array_unique(array_filter([$line->getOriginal('journal_entry_id'), $line->journal_entry_id])));
    }

    /** Before a query changes the lines of journals, because such a query passes by the models. */
    public function checkLinesOf(array $journalIds): void
    {
        $journals = DB::table('journal_entries')->whereIn('id', $journalIds)->where('status', 'posted')->get(['journal_date', 'created_by', 'reference_type']);
        foreach ($journals as $journal) {
            $this->assertOpen((int) $journal->created_by, $journal->journal_date, true);
            app(ModuleLock::class)->assertOpen((int) $journal->created_by, ModuleLock::modulesFor($journal->reference_type), $journal->journal_date, true);
        }
    }

    /**
     * Before an account is saved. The reports use its opening balance, normal balance, type and code for every month,
     * so these stay as they are for an account that has figures in a closed month.
     */
    public function checkAccount(ChartOfAccount $account): void
    {
        $opening = round((float) $account->opening_balance, 2);
        $before = round((float) ($account->exists ? $account->getOriginal('opening_balance') : 0), 2);
        $changed = $account->exists
            && array_filter(['normal_balance', 'account_type_id', 'account_code'], fn ($field) => (string) $account->getOriginal($field) !== (string) $account->$field);
        if ($opening === $before && !$changed) {
            return;
        }

        $company = (int) ($account->exists ? $account->getOriginal('created_by') : $account->created_by);
        $closedThrough = $this->lockedForPosting($company);
        if ($closedThrough === null) {
            return;
        }
        if ($opening !== $before) {
            throw new PeriodClosedException(__('The books are closed up to :date, so an opening balance cannot be changed. Ask the owner to open the months again.', ['date' => $closedThrough]));
        }
        if ($opening !== 0.0 || $this->hasFigures([$account->id], $closedThrough)) {
            throw new PeriodClosedException(__('This account has figures in a closed month, so its code, type and normal balance cannot be changed.'));
        }
    }

    /** Before an account type is saved: its category and code decide where its accounts stand in the reports. */
    public function checkAccountType(AccountType $type): void
    {
        if (!$type->exists || !array_filter(['category_id', 'code'], fn ($field) => (string) $type->getOriginal($field) !== (string) $type->$field)) {
            return;
        }

        $closedThrough = $this->lockedForPosting((int) $type->getOriginal('created_by'));
        if ($closedThrough === null) {
            return;
        }
        $accounts = DB::table('chart_of_accounts')->where('account_type_id', $type->id)->get(['id', 'opening_balance']);
        if ($accounts->contains(fn ($account) => (float) $account->opening_balance != 0) || $this->hasFigures($accounts->pluck('id')->all(), $closedThrough)) {
            throw new PeriodClosedException(__('Accounts of this type have figures in a closed month, so its category and code cannot be changed.'));
        }
    }

    private function hasFigures(array $accountIds, string $closedThrough): bool
    {
        return DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->whereIn('i.account_id', $accountIds)
            ->where('j.status', 'posted')
            ->where('j.journal_date', '<=', $closedThrough)
            ->exists();
    }

    /** Close every open month of the company of the signed-in user up to and including $month (Y-m). $unfinished: what the user was warned about. */
    public function close(string $month, string $unfinished = ''): void
    {
        $companyId = (int) creatorId();
        $last = $this->month($month);
        if ($last->endOfMonth()->toDateString() >= now()->toDateString()) {
            throw new \RuntimeException(__('Only a month that is over can be closed.'));
        }

        $this->change($companyId, function (object $row) use ($companyId, $last, $unfinished) {
            if ($row->closed_through && $last->toDateString() <= $row->closed_through) {
                throw new \RuntimeException(__('This month is already closed.'));
            }

            $first = $row->closed_through
                ? CarbonImmutable::parse($row->closed_through)->addDay()
                : $this->firstMonth($companyId, $last);
            $through = $last->endOfMonth()->toDateString();

            $unbalanced = $this->unbalancedJournals($companyId, $first->toDateString(), $through);
            if ($unbalanced->isNotEmpty()) {
                throw new \RuntimeException(__('These journals do not balance. Correct them first: :numbers', ['numbers' => $unbalanced->implode(', ')]));
            }

            $this->save($row, ['closed_from' => $row->closed_from ?? $first->toDateString(), 'closed_through' => $through]);
            for ($closed = $first; $closed <= $last; $closed = $closed->addMonth()) {
                $this->record($row, $companyId, $closed, 'closed', $unfinished !== '' && $closed->equalTo($last) ? ['unfinished' => $unfinished] : []);
            }
        });
    }

    /** Open the last closed month (Y-m) of the company of the signed-in user again. */
    public function reopen(string $month, string $reason): void
    {
        $companyId = (int) creatorId();
        $first = $this->month($month);
        $reason = trim($reason);
        if ($reason === '') {
            throw new \RuntimeException(__('Enter the reason for opening the month again.'));
        }

        $this->change($companyId, function (object $row) use ($companyId, $first, $reason) {
            if ($this->date($row->closed_through) !== $first->endOfMonth()->toDateString()) {
                throw new \RuntimeException(__('Only the last closed month can be opened again.'));
            }

            $wasFirst = $this->date($row->closed_from) === $first->toDateString();
            $this->save($row, $wasFirst
                ? ['closed_from' => null, 'closed_through' => null]
                : ['closed_through' => $first->subDay()->toDateString()]);
            $this->record($row, $companyId, $first, 'reopened', ['reason' => $reason]);
        });
    }

    /** Numbers of the posted journals whose lines do not balance. */
    public function unbalancedJournals(int $companyId, string $from, string $through): Collection
    {
        return DB::table('journal_entries as j')
            ->join('journal_entry_items as i', 'i.journal_entry_id', '=', 'j.id')
            ->where('j.created_by', $companyId)
            ->where('j.status', 'posted')
            ->whereBetween('j.journal_date', [$from, $through])
            ->groupBy('j.id', 'j.journal_number')
            ->havingRaw('ABS(SUM(i.debit_amount) - SUM(i.credit_amount)) >= 0.01')
            ->orderBy('j.id')
            ->limit(20)
            ->pluck('j.journal_number');
    }

    private function firstMonth(int $companyId, CarbonImmutable $last): CarbonImmutable
    {
        $date = DB::table('journal_entries')->where('created_by', $companyId)->where('status', 'posted')->min('journal_date');
        $first = $date ? CarbonImmutable::parse($date)->startOfMonth() : $last;

        return $first < $last ? $first : $last;
    }

    private function lockedForPosting(int $companyId): ?string
    {
        $read = fn () => DB::table(self::TABLE)->where('company_id', $companyId)->sharedLock()->first(['closed_through']);

        // A company made after the migration has no row yet. It is looked up without a lock first: two postings that both
        // lock the missing row would block each other when they add it.
        if (!DB::table(self::TABLE)->where('company_id', $companyId)->exists()) {
            $this->addRow($companyId);
        }

        return $this->date($read()?->closed_through);
    }

    private function change(int $companyId, \Closure $work): void
    {
        // Outside the transaction, so the first thing the transaction does is to lock the row. What it reads after that is up to date.
        $this->addRow($companyId);

        DB::transaction(fn () => $work(DB::table(self::TABLE)->where('company_id', $companyId)->lockForUpdate()->first()));
    }

    private function addRow(int $companyId): void
    {
        DB::table(self::TABLE)->insertOrIgnore(['company_id' => $companyId, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function save(object $row, array $values): void
    {
        DB::table(self::TABLE)->where('id', $row->id)->update($values + ['updated_at' => now()]);
    }

    private function record(object $row, int $companyId, CarbonImmutable $month, string $action, array $values): void
    {
        app(AuditTrail::class)->summary('accounting_period', $companyId, (int) $row->id, $month->format('Y-m'), $action,
            ['period_start' => $month->toDateString(), 'period_end' => $month->endOfMonth()->toDateString()] + $values);
    }

    private function month(string $month): CarbonImmutable
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw new \RuntimeException(__('Choose a valid month.'));
        }

        return CarbonImmutable::createFromFormat('!Y-m', $month);
    }

    private function date(?string $value): ?string
    {
        return $value === null ? null : substr($value, 0, 10);
    }
}
