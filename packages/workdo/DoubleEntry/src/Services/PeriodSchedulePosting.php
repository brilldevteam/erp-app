<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Models\PeriodSchedule;

/**
 * Finance phase 2 D2c (PROVISIONAL): posting of prepayment (bill line) and deferred revenue (invoice line) schedules.
 *
 * The source journal is never changed. If the source line is posted to the schedule's P&L account, activation posts
 * a deferral entry dated the source date that moves the amount to the balance account (deferred revenue: Dr revenue /
 * Cr deferred; prepayment: Dr prepaid / Cr expense). If the line is already posted to the balance account, no
 * deferral entry is needed. Each month then posts its share back (deferred revenue: Dr deferred / Cr revenue;
 * prepayment: Dr expense / Cr prepaid), dated the month end. Settling posts the rest at once. Every journal has a
 * unique (company, schedule, period) row, so nothing is posted twice. The P&L line keeps the source line's cost
 * centre and project. Accrual schedules stay preview only.
 */
class PeriodSchedulePosting
{
    public const ENABLED = 'period_schedule_posting_enabled';
    public const PERMISSION = 'post-period-schedules';
    private const TYPES = ['prepayment', 'deferred_revenue'];

    public function __construct(private PeriodSchedules $schedules) {}

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company) && PeriodSchedules::enabled($company);
    }

    /** Posted rows of a schedule, keyed by period. */
    public function postings(PeriodSchedule $schedule): array
    {
        return DB::table('period_schedule_postings')->where('company_id', $schedule->created_by)->where('period_schedule_id', $schedule->id)
            ->orderBy('id')->get()->keyBy('period')->map(fn ($r) => ['date' => $r->journal_date, 'amount' => (float) $r->amount,
                'journal_id' => (int) $r->journal_id, 'journal_number' => JournalEntry::whereKey($r->journal_id)->value('journal_number')])->all();
    }

    public function activate(PeriodSchedule $schedule): void
    {
        $company = $this->guard($schedule);
        DB::transaction(function () use ($schedule, $company) {
            $schedule = PeriodSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            if ($schedule->activated_at) {
                throw ValidationException::withMessages(['schedule' => __('This schedule is already active for posting.')]);
            }
            if (!in_array($schedule->type, self::TYPES, true)) {
                throw ValidationException::withMessages(['schedule' => __('Only prepayment and deferred revenue schedules can be posted. Accrual schedules stay a preview.')]);
            }
            $detail = $this->schedules->detail($schedule);
            $source = $detail['source'];
            if ($detail['flags'] !== []) {
                throw ValidationException::withMessages(['schedule' => __('Fix the schedule first: :flags', ['flags' => collect($detail['flags'])->pluck(1)->implode(' ')])]);
            }
            if (!$source || !$source['final'] || $source['cancelled']) {
                throw ValidationException::withMessages(['schedule' => __('The source document must be posted and not cancelled.')]);
            }
            // Which account did the source really post to? Read its posted journal: credits of an invoice, debits of a bill.
            $posted = $this->postedAccounts($schedule);
            $needsDeferral = in_array((int) $schedule->pl_account_id, $posted, true);
            if (!$needsDeferral && !in_array((int) $schedule->balance_account_id, $posted, true)) {
                throw ValidationException::withMessages(['schedule' => __('The source line must be posted to the schedule\'s profit or loss account or to its balance sheet account.')]);
            }
            if ($needsDeferral) {
                app(PeriodLock::class)->assertOpen($company, $source['date']);
                // Deferred revenue: Dr revenue / Cr deferred. Prepayment: Dr prepaid / Cr expense.
                [$debit, $credit] = $schedule->type === 'deferred_revenue'
                    ? [(int) $schedule->pl_account_id, (int) $schedule->balance_account_id]
                    : [(int) $schedule->balance_account_id, (int) $schedule->pl_account_id];
                $this->post($schedule, 'deferral', $source['date'], (float) $schedule->amount, $debit, $credit,
                    __('Deferral of :number (schedule :schedule)', ['number' => $source['number'], 'schedule' => $schedule->number]));
            }
            app(AuditTrail::class)->record($schedule, 'activated', fn () => $schedule->update(['activated_at' => now(), 'activated_by' => Auth::id()]));
        });
    }

    /** Posts every unposted month of active schedules up to $month (YYYY-MM). Returns the number of journals posted. */
    public function run(int $company, string $month): int
    {
        if ($company !== (int) creatorId()) {
            abort(404);
        }
        if (!Auth::user()?->can(self::PERMISSION)) {
            abort(403);
        }
        $this->assertEnabled($company);
        $end = CarbonImmutable::parse($month.'-01')->endOfMonth()->toDateString();
        if ($end > now()->endOfMonth()->toDateString()) {
            throw ValidationException::withMessages(['month' => __('A future month cannot be posted.')]);
        }
        app(PeriodLock::class)->assertOpen($company, $end);
        $posted = 0;
        $ids = PeriodSchedule::where('created_by', $company)->whereNotNull('activated_at')->whereNull('settled_at')->where('status', 'active')->pluck('id');
        foreach ($ids as $id) {
            $posted += DB::transaction(function () use ($id, $end) {
                $schedule = PeriodSchedule::whereKey($id)->lockForUpdate()->firstOrFail();
                if ($schedule->settled_at) {
                    return 0;
                }
                $done = $this->postings($schedule);
                $count = 0;
                foreach ($this->months($schedule) as $p) {
                    if ($p['to'] > $end || isset($done[$p['period']]) || $p['amount'] == 0.0) {
                        continue;
                    }
                    if (app(PeriodLock::class)->isClosed((int) $schedule->created_by, $p['to'])) {
                        continue;
                    }
                    [$debit, $credit] = $this->recognitionAccounts($schedule);
                    $this->post($schedule, $p['period'], $p['to'], $p['amount'], $debit, $credit,
                        __('Recognition :period of schedule :schedule', ['period' => $p['period'], 'schedule' => $schedule->number]));
                    $count++;
                }

                return $count;
            });
        }

        return $posted;
    }

    /** Posts everything not yet recognised in one entry dated today, and ends the schedule. */
    public function settle(PeriodSchedule $schedule, string $reason): float
    {
        $company = $this->guard($schedule);
        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => __('Give a reason for settling the schedule.')]);
        }
        $today = now()->toDateString();
        app(PeriodLock::class)->assertOpen($company, $today);

        return DB::transaction(function () use ($schedule, $reason, $today) {
            $schedule = PeriodSchedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            if (!$schedule->activated_at || $schedule->settled_at) {
                throw ValidationException::withMessages(['schedule' => __('Only an active, unsettled schedule can be settled.')]);
            }
            $done = $this->postings($schedule);
            $recognised = collect($done)->except(['deferral', 'settle'])->sum('amount');
            $rest = round((float) $schedule->amount - $recognised, 2);
            if ($rest >= 0.01) {
                [$debit, $credit] = $this->recognitionAccounts($schedule);
                $this->post($schedule, 'settle', $today, $rest, $debit, $credit, __('Settlement of schedule :schedule: :reason', ['schedule' => $schedule->number, 'reason' => $reason]));
            }
            app(AuditTrail::class)->record($schedule, 'settled', fn () => $schedule->update(['settled_at' => now(), 'notes' => mb_substr(trim(($schedule->notes ? $schedule->notes.' | ' : '').__('Settled: :reason', ['reason' => $reason])), 0, 500)]));

            return $rest;
        });
    }

    /** True when a document has an activated schedule that is not settled (it then cannot be reverted or cancelled). */
    public static function blocksSource(string $sourceType, int $documentId): bool
    {
        return \Illuminate\Support\Facades\Schema::hasColumn('period_schedules', 'activated_at')
            && PeriodSchedule::where('source_type', $sourceType)->where('source_id', $documentId)->whereNotNull('activated_at')->whereNull('settled_at')->exists();
    }

    /** Accounts the source document's posted journal credited (invoice) or debited (bill). */
    private function postedAccounts(PeriodSchedule $schedule): array
    {
        $sales = $schedule->source_type === 'sales_invoice';
        $journals = JournalEntry::where('created_by', $schedule->created_by)->where('reference_id', $schedule->source_id)->where('status', 'posted')
            ->whereIn('reference_type', $sales ? ['sales_invoice', 'service_invoice'] : ['purchase_invoice'])->pluck('id');

        return JournalEntryItem::whereIn('journal_entry_id', $journals)->where($sales ? 'credit_amount' : 'debit_amount', '>', 0)
            ->pluck('account_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function months(PeriodSchedule $schedule): array
    {
        return $this->schedules->periods((float) $schedule->amount, $schedule->start_date->toDateString(), $schedule->end_date->toDateString(), $schedule->method);
    }

    private function recognitionAccounts(PeriodSchedule $schedule): array
    {
        // Deferred revenue: Dr deferred / Cr revenue. Prepayment: Dr expense / Cr prepaid.
        return $schedule->type === 'deferred_revenue'
            ? [(int) $schedule->balance_account_id, (int) $schedule->pl_account_id]
            : [(int) $schedule->pl_account_id, (int) $schedule->balance_account_id];
    }

    private function guard(PeriodSchedule $schedule): int
    {
        $company = (int) $schedule->created_by;
        if ($company !== (int) creatorId()) {
            abort(404);
        }
        if (!Auth::user()?->can(self::PERMISSION)) {
            abort(403);
        }
        $this->assertEnabled($company);

        return $company;
    }

    private function assertEnabled(int $company): void
    {
        if (!self::enabled($company)) {
            throw ValidationException::withMessages(['schedule' => ProvisionalFeatures::allowed()
                ? __('Schedule posting is switched off.') : ProvisionalFeatures::lockedMessage()]);
        }
    }

    private function post(PeriodSchedule $schedule, string $period, string $date, float $amount, int $debit, int $credit, string $description): JournalEntry
    {
        $company = (int) $schedule->created_by;
        $amount = round($amount, 2);
        $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
        $line = $this->sourceDimensions($schedule);
        $journal = JournalEntry::create([
            'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => 'period_schedule', 'reference_id' => $schedule->id,
            'description' => mb_substr($description, 0, 500), 'total_debit' => $amount, 'total_credit' => $amount,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $amount, 'base_amount' => $amount,
            'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
        ]);
        $pl = (int) $schedule->pl_account_id;
        foreach ([[$debit, $amount, 0], [$credit, 0, $amount]] as [$account, $dr, $cr]) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $account, 'description' => mb_substr($description, 0, 255),
                'cost_centre_id' => $account === $pl ? $line['cost_centre_id'] : null, 'project_id' => $account === $pl ? $line['project_id'] : null,
                'debit_amount' => $dr, 'credit_amount' => $cr, 'creator_id' => Auth::id(), 'created_by' => $company]);
        }
        try {
            DB::table('period_schedule_postings')->insert(['company_id' => $company, 'period_schedule_id' => $schedule->id, 'period' => $period,
                'journal_date' => $date, 'amount' => $amount, 'journal_id' => $journal->id, 'creator_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['schedule' => __('This period of the schedule is already posted.')]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal;
    }

    /** Cost centre and project of the source line (null when the table has no such column). */
    private function sourceDimensions(PeriodSchedule $schedule): array
    {
        $table = $schedule->source_type === 'sales_invoice' ? 'sales_invoice_items' : 'purchase_invoice_items';
        $row = DB::table($table)->where('id', $schedule->source_line_id)->first();
        $doc = $schedule->source_type === 'sales_invoice' ? DB::table('sales_invoices')->where('id', $schedule->source_id)->first(['cost_centre_id']) : null;

        return [
            'cost_centre_id' => $row->cost_centre_id ?? ($doc->cost_centre_id ?? null),
            'project_id' => $row->project_id ?? null,
        ];
    }
}
