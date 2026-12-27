<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Finance phase 2 E2c (PROVISIONAL, Shakir #8 part 2): the group adjustment ledger, ownership confirmations and the
 * group period lock (plan sections 16 and 16.11). Group adjustments are kept in their own tables in the home (group)
 * chart and never reach any company's journals, ledgers or reports. Every write rechecks the switch and member access
 * inside its transaction; the controller checks the permission.
 */
class GroupConsolidation
{
    public const SUPPORTED_PERCENT = 100.0;

    public function __construct(private GroupTranslation $translation)
    {
    }

    public static function ready(): bool
    {
        return GroupTranslation::ready() && Schema::hasTable('group_adjustments') && Schema::hasTable('group_period_locks');
    }

    /** Switched on for the home company: the E2b switch covers maps, rates, closes, adjustments and statements. */
    public static function on(?int $home = null): bool
    {
        return self::ready() && GroupTranslation::on($home);
    }

    private function refuseOff(int $home): void
    {
        if (!self::on($home)) {
            throw ValidationException::withMessages(['enabled' => __('Group translation is switched off. Switch it on first.')]);
        }
    }

    // ---------------------------------------------------------------- group period lock

    /** The last date of the closed group periods, or null when none is closed. */
    public function lockedThrough(int $home): ?string
    {
        $row = DB::table('group_period_locks')->where('created_by', $home)->orderByDesc('id')->first();

        return $row?->closed_through ? (string) $row->closed_through : null;
    }

    /** A date in the canonical Y-m-d form, so the lock and period comparisons (string compares) cannot be bypassed. */
    public static function day(string $date): string
    {
        return \Carbon\Carbon::parse($date)->toDateString();
    }

    public function assertOpen(int $home, string $date): void
    {
        $date = self::day($date);
        $through = $this->lockedThrough($home);
        if ($through !== null && $date <= $through) {
            throw ValidationException::withMessages(['date' => __('The group period up to :date is closed. Reopen it first.', ['date' => $through])]);
        }
    }

    public function closePeriod(int $home, string $through, string $reason): void
    {
        $through = self::day($through);
        DB::transaction(function () use ($home, $through, $reason) {
            $this->refuseOff($home);
            DB::table('group_period_locks')->where('created_by', $home)->lockForUpdate()->get();
            $current = $this->lockedThrough($home);
            if ($current !== null && $through <= $current) {
                throw ValidationException::withMessages(['closed_through' => __('Choose a date after the current group lock (:date).', ['date' => $current])]);
            }
            if (DB::table('group_adjustments')->where('created_by', $home)->where('status', 'draft')->where('period_to', '<=', $through)->exists()) {
                throw ValidationException::withMessages(['closed_through' => __('Draft group adjustments are waiting in this range. Post or discard them first.')]);
            }
            $id = DB::table('group_period_locks')->insertGetId(['created_by' => $home, 'closed_through' => $through, 'previous_through' => $current,
                'action' => 'close', 'reason' => $reason, 'set_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_period_lock', $home, $id, 'Group period closed through '.$through, 'created',
                ['closed_through' => $through, 'previous_through' => $current, 'reason' => $reason]);
        });
    }

    /** Reopen the latest close only: the lock goes back to the date it had before that close. */
    public function reopenPeriod(int $home, string $reason): void
    {
        DB::transaction(function () use ($home, $reason) {
            $this->refuseOff($home);
            $rows = DB::table('group_period_locks')->where('created_by', $home)->orderByDesc('id')->lockForUpdate()->get();
            $latest = $rows->first();
            if (!$latest || $latest->closed_through === null) {
                throw ValidationException::withMessages(['reason' => __('No group period is closed.')]);
            }
            // The lock goes back to what it was before the close that set the current date.
            $setter = $rows->first(fn ($r) => $r->action === 'close' && (string) $r->closed_through === (string) $latest->closed_through);
            $previous = $setter?->previous_through;
            $id = DB::table('group_period_locks')->insertGetId(['created_by' => $home, 'closed_through' => $previous, 'previous_through' => $latest->closed_through,
                'action' => 'reopen', 'reason' => $reason, 'set_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_period_lock', $home, $id, 'Group period reopened from '.$latest->closed_through, 'updated',
                ['closed_through' => $previous, 'reopened_from' => $latest->closed_through, 'reason' => $reason]);
        });
    }

    public function lockHistory(int $home): array
    {
        $rows = DB::table('group_period_locks')->where('created_by', $home)->orderByDesc('id')->limit(30)->get();
        $names = DB::table('users')->whereIn('id', $rows->pluck('set_by')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => ['id' => (int) $r->id, 'action' => $r->action, 'closed_through' => $r->closed_through, 'previous_through' => $r->previous_through,
            'reason' => $r->reason, 'by' => $names[$r->set_by] ?? null, 'at' => (string) $r->created_at])->all();
    }

    // ---------------------------------------------------------------- ownership

    public function confirmOwnership(int $home, int $member, float $percent, string $effectiveFrom, string $evidence): int
    {
        $effectiveFrom = self::day($effectiveFrom);
        return DB::transaction(function () use ($home, $member, $percent, $effectiveFrom, $evidence) {
            $this->refuseOff($home);
            $this->translation->member($home, $member);
            if (abs($percent - self::SUPPORTED_PERCENT) > 0.00005) {
                throw ValidationException::withMessages(['percent' => __('Only 100% ownership is supported. Non-controlling interest is not supported yet.')]);
            }
            $this->assertOpen($home, $effectiveFrom);
            $current = DB::table('group_ownership')->where('created_by', $home)->where('member_company_id', $member)->where('effective_from', $effectiveFrom)
                ->where('active', true)->lockForUpdate()->first();
            if ($current) {
                DB::table('group_ownership')->where('id', $current->id)->update(['status' => 'superseded', 'active' => null, 'updated_at' => now()]);
            }
            $id = DB::table('group_ownership')->insertGetId(['created_by' => $home, 'member_company_id' => $member, 'percent' => $percent,
                'effective_from' => $effectiveFrom, 'evidence' => $evidence, 'status' => 'active', 'active' => true, 'confirmed_by' => Auth::id(),
                'confirmed_at' => now(), 'superseded_id' => $current->id ?? null, 'created_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_ownership', $home, $id, 'Ownership of company '.$member, 'created',
                ['member_company_id' => $member, 'percent' => $percent, 'effective_from' => $effectiveFrom, 'evidence' => $evidence, 'superseded_id' => $current->id ?? null]);

            return $id;
        });
    }

    /** The active confirmation in force on $date (latest effective_from on or before it), or null. */
    public function ownershipOn(int $home, int $member, string $date): ?object
    {
        return DB::table('group_ownership')->where('created_by', $home)->where('member_company_id', $member)->where('active', true)
            ->where('effective_from', '<=', $date)->orderByDesc('effective_from')->first();
    }

    public function ownership(int $home): array
    {
        $members = $this->translation->members($home);
        $rows = DB::table('group_ownership')->where('created_by', $home)->whereIn('member_company_id', array_keys($members) ?: [0])
            ->orderByDesc('effective_from')->orderByDesc('id')->limit(100)->get();
        $names = DB::table('users')->whereIn('id', $rows->pluck('confirmed_by')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => ['id' => (int) $r->id, 'member_company_id' => (int) $r->member_company_id, 'member' => $members[$r->member_company_id] ?? '',
            'percent' => (float) $r->percent, 'effective_from' => (string) $r->effective_from, 'evidence' => $r->evidence, 'status' => $r->status,
            'by' => $names[$r->confirmed_by] ?? null, 'at' => (string) $r->confirmed_at])->all();
    }

    // ---------------------------------------------------------------- group adjustments

    /** Home chart accounts that can carry a group adjustment line: non-parent, with a category. */
    public function groupAccounts(int $home): array
    {
        return array_filter($this->translation->accounts($home), fn ($a) => $a['category'] !== null && !$a['parent']);
    }

    /**
     * Validate lines [['group_account_id','member_company_id'?,'debit','credit','description'?]] and return them cleaned.
     * Lines must balance to the cent; accounts must be usable home accounts; a member must be readable now.
     */
    private function cleanLines(int $home, array $lines): array
    {
        $accounts = $this->groupAccounts($home);
        $members = $this->translation->members($home);
        $out = [];
        $dr = 0.0;
        $cr = 0.0;
        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            if ($debit < 0 || $credit < 0 || ($debit > 0 && $credit > 0) || ($debit == 0 && $credit == 0)) {
                throw ValidationException::withMessages(['lines' => __('Each line needs either a debit or a credit, not both and not zero.')]);
            }
            $account = (int) ($line['group_account_id'] ?? 0);
            if (!isset($accounts[$account])) {
                throw ValidationException::withMessages(['lines' => __('Each line needs an account of this company\'s chart that is not a parent account and has a category.')]);
            }
            $member = isset($line['member_company_id']) && $line['member_company_id'] !== '' && $line['member_company_id'] !== null ? (int) $line['member_company_id'] : null;
            if ($member !== null && !isset($members[$member])) {
                throw ValidationException::withMessages(['lines' => __('A line names a company that is not a group company you can read now.')]);
            }
            $dr += $debit;
            $cr += $credit;
            $out[] = ['group_account_id' => $account, 'member_company_id' => $member, 'debit' => $debit, 'credit' => $credit,
                'description' => isset($line['description']) ? mb_substr((string) $line['description'], 0, 255) : null,
                'source_type' => $line['source_type'] ?? null, 'source_id' => $line['source_id'] ?? null];
        }
        if (count($out) < 2) {
            throw ValidationException::withMessages(['lines' => __('An adjustment needs at least two lines.')]);
        }
        if (abs(round($dr - $cr, 2)) >= 0.005) {
            throw ValidationException::withMessages(['lines' => __('Debits and credits must be equal (difference :diff).', ['diff' => round($dr - $cr, 2)])]);
        }

        return $out;
    }

    private function insertLines(int $adjustmentId, array $lines): void
    {
        foreach ($lines as $l) {
            DB::table('group_adjustment_lines')->insert($l + ['adjustment_id' => $adjustmentId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** A manual draft adjustment. */
    public function createManual(int $home, string $from, string $to, string $reason, ?string $reference, bool $carryForward, array $lines): int
    {
        [$from, $to] = [self::day($from), self::day($to)];
        return DB::transaction(function () use ($home, $from, $to, $reason, $reference, $carryForward, $lines) {
            $this->refuseOff($home);
            if ($to < $from) {
                throw ValidationException::withMessages(['period_to' => __('The to date must be on or after the from date.')]);
            }
            $this->assertOpen($home, $to);
            $clean = $this->cleanLines($home, $lines);
            $id = DB::table('group_adjustments')->insertGetId(['created_by' => $home, 'period_from' => $from, 'period_to' => $to, 'kind' => 'manual',
                'reference' => $reference, 'reason' => $reason, 'status' => 'draft', 'active' => null, 'carry_forward' => $carryForward,
                'entered_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            $this->insertLines($id, $clean);
            app(AuditTrail::class)->summary('group_adjustment', $home, $id, 'Group adjustment '.($reference ?: $id), 'created',
                ['kind' => 'manual', 'period_to' => $to, 'carry_forward' => $carryForward, 'total' => round(array_sum(array_column($clean, 'debit')), 2)]);

            return $id;
        });
    }

    private function lockedAdjustment(int $home, int $id): object
    {
        $row = DB::table('group_adjustments')->where('id', $id)->where('created_by', $home)->lockForUpdate()->first();
        abort_unless($row, 404);

        return $row;
    }

    /** Lines of an adjustment that name a member the home company can no longer read. */
    private function hiddenMembers(int $home, int $id): array
    {
        $members = $this->translation->members($home);

        return DB::table('group_adjustment_lines')->where('adjustment_id', $id)->whereNotNull('member_company_id')->pluck('member_company_id')
            ->map(fn ($m) => (int) $m)->unique()->reject(fn ($m) => isset($members[$m]))->values()->all();
    }

    /** Post a draft: a different user from the enterer; lines, members and the group lock are checked again. */
    public function post(int $home, int $id): void
    {
        DB::transaction(function () use ($home, $id) {
            $this->refuseOff($home);
            $row = $this->lockedAdjustment($home, $id);
            if ($row->status !== 'draft') {
                throw ValidationException::withMessages(['adjustment' => __('Only a draft adjustment can be posted.')]);
            }
            if ((int) $row->entered_by === (int) Auth::id()) {
                throw ValidationException::withMessages(['adjustment' => __('An adjustment must be posted by a different user from the one who entered it.')]);
            }
            $this->assertOpen($home, (string) $row->period_to);
            if ($row->member_company_id !== null) {
                $this->translation->member($home, (int) $row->member_company_id);
            }
            $lines = DB::table('group_adjustment_lines')->where('adjustment_id', $id)->get()->map(fn ($l) => (array) $l)->all();
            $this->cleanLines($home, $lines);   // accounts and members still valid, still balanced
            if (!$this->checkProposal($home, $row)) {
                throw ValidationException::withMessages(['adjustment' => __('The documents, links or maps behind this elimination changed. It is now stale: discard it and propose again.')]);
            }
            DB::table('group_adjustments')->where('id', $id)->update(['status' => 'posted', 'approved_by' => Auth::id(), 'approved_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_adjustment', $home, $id, 'Group adjustment '.($row->reference ?: $id), 'approved', ['period_to' => $row->period_to]);
        });
    }

    /** Discard a draft (the enterer or an approver). */
    public function discard(int $home, int $id, bool $canApprove): void
    {
        DB::transaction(function () use ($home, $id, $canApprove) {
            $this->refuseOff($home);
            $row = $this->lockedAdjustment($home, $id);
            if (!in_array($row->status, ['draft', 'stale'], true)) {
                throw ValidationException::withMessages(['adjustment' => __('Only a draft adjustment can be discarded.')]);
            }
            if (!$canApprove && (int) $row->entered_by !== (int) Auth::id()) {
                throw ValidationException::withMessages(['adjustment' => __('Only the user who entered it or an approver can discard this draft.')]);
            }
            DB::table('group_adjustments')->where('id', $id)->update(['status' => 'discarded', 'active' => null, 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_adjustment', $home, $id, 'Group adjustment '.($row->reference ?: $id), 'deleted', ['status' => 'discarded']);
        });
    }

    /**
     * Cancel a posted adjustment: a posted compensating entry (debits and credits swapped) is added in an open group
     * period ending $periodTo. The original stays posted-and-counted with status cancelled; the pair nets to zero.
     */
    public function cancel(int $home, int $id, string $periodFrom, string $periodTo, string $reason): int
    {
        [$periodFrom, $periodTo] = [self::day($periodFrom), self::day($periodTo)];
        return DB::transaction(function () use ($home, $id, $periodFrom, $periodTo, $reason) {
            $this->refuseOff($home);
            $row = $this->lockedAdjustment($home, $id);
            if ($row->status !== 'posted') {
                throw ValidationException::withMessages(['adjustment' => __('Only a posted adjustment can be cancelled.')]);
            }
            if ($row->kind === 'cancellation') {
                throw ValidationException::withMessages(['adjustment' => __('A cancelling entry cannot itself be cancelled. Enter a new adjustment instead.')]);
            }
            if ($periodTo < (string) $row->period_to || $periodTo < $periodFrom) {
                throw ValidationException::withMessages(['period_to' => __('The cancelling entry must be dated on or after the original (:date).', ['date' => $row->period_to])]);
            }
            $this->assertOpen($home, $periodTo);
            if ($hidden = $this->hiddenMembers($home, $id)) {
                throw ValidationException::withMessages(['adjustment' => __('This adjustment names a company you can no longer read.')]);
            }
            $lines = DB::table('group_adjustment_lines')->where('adjustment_id', $id)->get();
            $new = DB::table('group_adjustments')->insertGetId(['created_by' => $home, 'period_from' => $periodFrom, 'period_to' => $periodTo, 'kind' => 'cancellation',
                'reference' => 'CANCEL '.($row->reference ?: $id), 'reason' => $reason, 'status' => 'posted', 'active' => null, 'carry_forward' => (bool) $row->carry_forward,
                'member_company_id' => $row->member_company_id, 'entered_by' => Auth::id(), 'approved_by' => Auth::id(), 'approved_at' => now(),
                'cancels_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            $this->insertLines($new, $lines->map(fn ($l) => ['group_account_id' => (int) $l->group_account_id, 'member_company_id' => $l->member_company_id,
                'debit' => (float) $l->credit, 'credit' => (float) $l->debit, 'description' => $l->description, 'source_type' => 'group_adjustment', 'source_id' => $id])->all());
            DB::table('group_adjustments')->where('id', $id)->update(['status' => 'cancelled', 'cancelled_by' => Auth::id(), 'cancelled_at' => now(),
                'cancel_reason' => $reason, 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_adjustment', $home, $id, 'Group adjustment '.($row->reference ?: $id), 'cancelled', ['compensating_id' => $new, 'reason' => $reason]);

            return $new;
        });
    }

    /**
     * Posted (or posted-then-cancelled) adjustment lines that affect a statement for the period [$from, $to]:
     * every line of adjustments dated in the period; from earlier periods only carry_forward entries
     * (balance-sheet lines as they are, income and expense lines flagged `earlier_pl` for retained earnings).
     */
    public function effectiveLines(int $home, string $from, string $to): array
    {
        $accounts = $this->translation->accounts($home);
        $rows = DB::table('group_adjustment_lines as l')->join('group_adjustments as a', 'a.id', '=', 'l.adjustment_id')
            ->where('a.created_by', $home)->whereNotNull('a.approved_at')->whereIn('a.status', ['posted', 'cancelled'])
            ->where('a.period_to', '<=', $to)
            ->where(fn ($w) => $w->where('a.period_to', '>=', $from)->orWhere('a.carry_forward', true))
            ->get(['l.*', 'a.period_to', 'a.kind', 'a.reference']);
        $out = [];
        foreach ($rows as $l) {
            $cat = $accounts[$l->group_account_id]['category'] ?? null;
            $out[] = ['adjustment_id' => (int) $l->adjustment_id, 'group_account_id' => (int) $l->group_account_id, 'member_company_id' => $l->member_company_id ? (int) $l->member_company_id : null,
                'net' => round((float) $l->debit - (float) $l->credit, 2), 'category' => $cat,
                'earlier_pl' => (string) $l->period_to < $from && in_array($cat, ['revenue', 'expenses'], true)];
        }

        return $out;
    }

    /** Adjustments list for the page; lines naming an unreadable member are hidden with a note. */
    public function adjustments(int $home): array
    {
        $members = $this->translation->members($home);
        $accounts = $this->translation->accounts($home);
        $rows = DB::table('group_adjustments')->where('created_by', $home)->orderByDesc('period_to')->orderByDesc('id')->limit(200)->get();
        $lines = DB::table('group_adjustment_lines')->whereIn('adjustment_id', $rows->pluck('id'))->get()->groupBy('adjustment_id');
        $names = DB::table('users')->whereIn('id', $rows->pluck('entered_by')->merge($rows->pluck('approved_by'))->filter())->pluck('name', 'id');

        return $rows->map(function ($r) use ($members, $accounts, $lines, $names) {
            $mine = $lines[$r->id] ?? collect();
            $hidden = $mine->contains(fn ($l) => $l->member_company_id && !isset($members[$l->member_company_id]))
                || ($r->member_company_id && !isset($members[$r->member_company_id]));

            return ['id' => (int) $r->id, 'period_from' => (string) $r->period_from, 'period_to' => (string) $r->period_to, 'kind' => $r->kind,
                'reference' => $r->reference, 'reason' => $r->reason, 'status' => $r->status, 'carry_forward' => (bool) $r->carry_forward,
                'entered_by' => (int) $r->entered_by, 'entered_name' => $names[$r->entered_by] ?? null, 'approved_name' => $names[$r->approved_by] ?? null,
                'cancels_id' => $r->cancels_id ? (int) $r->cancels_id : null, 'hidden' => $hidden,
                'total' => round((float) $mine->sum('debit'), 2),
                'member' => $r->member_company_id ? ($members[$r->member_company_id] ?? '') : null,
                'source' => $hidden || !$r->source ? null : json_decode((string) $r->source, true),
                'lines' => $hidden ? [] : $mine->map(fn ($l) => ['account' => isset($accounts[$l->group_account_id]) ? $accounts[$l->group_account_id]['code'].' - '.$accounts[$l->group_account_id]['name'] : '?',
                    'member' => $l->member_company_id ? ($members[$l->member_company_id] ?? '') : null, 'debit' => (float) $l->debit, 'credit' => (float) $l->credit,
                    'description' => $l->description])->values()->all()];
        })->all();
    }

    // ---------------------------------------------------------------- elimination proposals (E2c-2)

    private const TAX_DESCRIPTIONS = ['Sales tax collected', 'Purchase tax paid'];

    /**
     * Open amount of an invoice or bill on $date, rebuilt from dated payment allocations (credit and debit notes are
     * applied through payments) and dated write-offs. Returns ['open' => ?float, 'reason' => ?string]: open is null when
     * the document cannot be explained (cancelled, a draft, an undated note application, or today's balance not matching).
     */
    public function openAt(int $company, string $type, int $id, string $date): array
    {
        [$table, $allocations, $payments] = $type === 'sales_invoice'
            ? ['sales_invoices', 'customer_payment_allocations', 'customer_payments'] : ['purchase_invoices', 'vendor_payment_allocations', 'vendor_payments'];
        $doc = DB::table($table)->where('id', $id)->where('created_by', $company)->first();
        if (!$doc) {
            return ['open' => null, 'reason' => __('Document not found')];
        }
        if (in_array($doc->status, ['draft', 'cancelled'], true)) {
            return ['open' => null, 'reason' => __('Document is :status', ['status' => $doc->status])];
        }
        if ((string) $doc->invoice_date > $date) {
            return ['open' => 0.0, 'reason' => null];
        }
        $alloc = DB::table("{$allocations} as a")->join("{$payments} as p", 'p.id', '=', 'a.payment_id')
            ->where('p.created_by', $company)->where('a.invoice_id', $id)->whereNotIn('p.status', ['cancelled', 'void', 'draft'])
            ->selectRaw('COALESCE(SUM(CASE WHEN p.payment_date <= ? THEN a.allocated_amount ELSE 0 END), 0) as to_date, COALESCE(SUM(a.allocated_amount), 0) as all_time', [$date])->first();
        $offToDate = 0.0;
        $offNow = 0.0;
        if ($type === 'sales_invoice' && Schema::hasTable('invoice_write_offs')) {
            $offs = DB::table('invoice_write_offs')->where('company_id', $company)->where('sales_invoice_id', $id)->get();
            foreach ($offs as $o) {
                $offNow += $o->status === 'posted' ? (float) $o->amount : 0;
                $cancelledLater = $o->status === 'cancelled' && $o->cancelled_at && substr((string) $o->cancelled_at, 0, 10) > $date;
                if ((string) $o->write_off_date <= $date && ($o->status === 'posted' || $cancelledLater)) {
                    $offToDate += (float) $o->amount;
                }
            }
        }
        if ($type === 'purchase_invoice' && abs((float) ($doc->debit_note_applied ?? 0)) >= 0.005) {
            return ['open' => null, 'reason' => __('A debit note was applied without a date')];
        }
        $explained = round((float) $doc->total_amount - (float) $alloc->all_time - $offNow, 2);
        if (abs($explained - round((float) $doc->balance_amount, 2)) >= 0.005) {
            return ['open' => null, 'reason' => __('Payments and write-offs do not explain today\'s balance (:explained against :balance)', ['explained' => $explained, 'balance' => round((float) $doc->balance_amount, 2)])];
        }

        return ['open' => round((float) $doc->total_amount - (float) $alloc->to_date - $offToDate, 2), 'reason' => null];
    }

    /**
     * The posted journal lines of one invoice or bill, split into its control line (the only asset debit for a sales
     * document, the only liability credit for a bill), its tax lines and its net lines by account. Never uses account codes.
     */
    public function documentLines(int $company, string $type, int $id): array
    {
        $refTypes = $type === 'sales_invoice' ? ['sales_invoice', 'service_invoice'] : ['purchase_invoice'];
        $journals = DB::table('journal_entries')->where('created_by', $company)->whereIn('reference_type', $refTypes)->where('reference_id', $id)->get(['id', 'status']);
        if ($journals->count() !== 1 || $journals->first()->status !== 'posted') {
            return ['error' => $journals->isEmpty() ? __('No posted journal for this document') : __('The document journal is reversed or there is more than one')];
        }
        $accounts = $this->translation->accounts($company);
        $lines = DB::table('journal_entry_items')->where('journal_entry_id', $journals->first()->id)->get(['account_id', 'debit_amount', 'credit_amount', 'description']);
        $control = [];
        $tax = 0.0;
        $net = [];
        $stock = false;
        foreach ($lines as $l) {
            $cat = $accounts[$l->account_id]['category'] ?? null;
            $dr = (float) $l->debit_amount;
            $cr = (float) $l->credit_amount;
            if (in_array((string) $l->description, self::TAX_DESCRIPTIONS, true)) {
                $tax += $dr + $cr;
                continue;
            }
            if ($type === 'sales_invoice' && $dr > 0 && $cat === 'assets') {
                $control[] = ['account_id' => (int) $l->account_id, 'amount' => $dr];
            } elseif ($type === 'purchase_invoice' && $cr > 0 && $cat === 'liabilities') {
                $control[] = ['account_id' => (int) $l->account_id, 'amount' => $cr];
            } else {
                $amount = $type === 'sales_invoice' ? $cr - $dr : $dr - $cr;
                $net[(int) $l->account_id] = round(($net[(int) $l->account_id] ?? 0) + $amount, 2);
                $stock = $stock || ($type === 'purchase_invoice' && $cat === 'assets');
            }
        }
        if (count($control) !== 1) {
            return ['error' => __('The document journal has :n control lines (expected one)', ['n' => count($control)])];
        }

        return ['control' => $control[0]['account_id'], 'control_amount' => round($control[0]['amount'], 2), 'tax' => round($tax, 2),
            'net' => array_filter($net, fn ($v) => abs($v) >= 0.005), 'stock' => $stock];
    }

    /** A member or home account mapped to its group account (home accounts map to themselves). */
    private function groupAccount(int $home, int $company, int $accountId, array &$resolved): ?int
    {
        if ($company === $home) {
            return $accountId;
        }
        $resolved[$company] ??= $this->translation->resolve($home, $company);

        return $resolved[$company][$accountId]['group_account_id'] ?? null;
    }

    /** Allocate $amount over [key => weight] in proportion, cents rounded, residual on the largest weight (then lowest key). */
    public static function allocate(float $amount, array $weights): array
    {
        $total = array_sum($weights);
        if ($total <= 0) {
            return [];
        }
        $out = [];
        foreach ($weights as $k => $w) {
            $out[$k] = round($amount * $w / $total, 2);
        }
        $largest = null;
        foreach ($weights as $k => $w) {
            if ($largest === null || $w > $weights[$largest] || ($w == $weights[$largest] && $k < $largest)) {
                $largest = $k;
            }
        }
        $out[$largest] = round($out[$largest] + round($amount - array_sum($out), 2), 2);

        return $out;
    }

    /**
     * Build (without saving) the balance or trade elimination for one member and period: lines, pairs, differences,
     * exclusions, flags and a fingerprint of every source it used.
     */
    public function buildProposal(int $home, int $member, string $kind, string $from, string $to): array
    {
        [$from, $to] = [self::day($from), self::day($to)];
        $this->translation->member($home, $member);
        $groupCurrency = GroupReporting::currency($home);
        if (GroupReporting::currency($member) !== $groupCurrency) {
            throw ValidationException::withMessages(['kind' => __('Eliminations are made only for companies that keep their books in the group currency (:c). This company\'s intercompany balances stay uneliminated and the statements are Partial.', ['c' => $groupCurrency ?? '?'])]);
        }
        $links = DB::table('intercompany_document_links')->where('created_by', $home)->where('member_company_id', $member)->where('status', 'confirmed')->where('active', true)->orderBy('id')->get();
        $resolved = [];
        $lines = [];
        $pairs = [];
        $excluded = [];
        $flags = [];
        $add = function (int $account, ?int $company, float $dr, float $cr, string $type, int $sourceId) use (&$lines, $home) {
            $key = $account.'|'.($company === $home ? '' : $company).'|'.($dr > 0 ? 'd' : 'c');
            $lines[$key] ??= ['group_account_id' => $account, 'member_company_id' => $company === $home ? null : $company, 'debit' => 0.0, 'credit' => 0.0,
                'description' => null, 'source_type' => 'intercompany_link', 'source_id' => $sourceId];
            $lines[$key]['debit'] = round($lines[$key]['debit'] + $dr, 2);
            $lines[$key]['credit'] = round($lines[$key]['credit'] + $cr, 2);
        };
        foreach ($links as $link) {
            $sides = [[$home, $link->home_type, (int) $link->home_id], [$member, $link->member_type, (int) $link->member_id]];
            $label = $link->home_type.' #'.$link->home_id.' / '.$link->member_type.' #'.$link->member_id;
            if (in_array($link->home_type, ['credit_note', 'debit_note'], true)) {
                if ($kind === 'elimination_balance') {
                    $excluded[] = ['link_id' => (int) $link->id, 'pair' => $label, 'reason' => __('A linked note reduces its invoice through its dated application; it is not eliminated as a balance of its own.')];
                }
                continue;
            }
            $docs = [];
            foreach ($sides as [$company, $type, $id]) {
                $doc = DB::table($type === 'sales_invoice' ? 'sales_invoices' : 'purchase_invoices')->where('id', $id)->where('created_by', $company)->first(['invoice_date', 'currency_code', 'status', 'updated_at']);
                $docs[] = ['company' => $company, 'type' => $type, 'id' => $id, 'row' => $doc, 'lines' => $this->documentLines($company, $type, $id)];
            }
            $why = null;
            foreach ($docs as $d) {
                if (!$d['row']) {
                    $why = __('Document not found');
                } elseif ($d['row']->currency_code && $d['row']->currency_code !== $groupCurrency) {
                    $why = __('Document in :c, not the group currency', ['c' => $d['row']->currency_code]);
                } elseif (isset($d['lines']['error'])) {
                    $why = $d['lines']['error'];
                }
                if ($why) {
                    break;
                }
            }
            if ($why) {
                $excluded[] = ['link_id' => (int) $link->id, 'pair' => $label, 'reason' => $why];
                continue;
            }
            $sale = $docs[0]['type'] === 'sales_invoice' ? $docs[0] : $docs[1];
            $bill = $docs[0]['type'] === 'sales_invoice' ? $docs[1] : $docs[0];

            if ($kind === 'elimination_balance') {
                $a = $this->openAt($sale['company'], 'sales_invoice', $sale['id'], $to);
                $b = $this->openAt($bill['company'], 'purchase_invoice', $bill['id'], $to);
                if ($a['open'] === null || $b['open'] === null) {
                    $excluded[] = ['link_id' => (int) $link->id, 'pair' => $label, 'reason' => $a['reason'] ?? $b['reason']];
                    continue;
                }
                $ar = $this->groupAccount($home, $sale['company'], $sale['lines']['control'], $resolved);
                $ap = $this->groupAccount($home, $bill['company'], $bill['lines']['control'], $resolved);
                if (!$ar || !$ap) {
                    $excluded[] = ['link_id' => (int) $link->id, 'pair' => $label, 'reason' => __('A control account is not mapped to a group account')];
                    continue;
                }
                $amount = round(min($a['open'], $b['open']), 2);
                $pairs[] = ['link_id' => (int) $link->id, 'pair' => $label, 'receivable_open' => $a['open'], 'payable_open' => $b['open'], 'eliminated' => $amount,
                    'difference' => round($a['open'] - $b['open'], 2)];
                if ($amount >= 0.005) {
                    $add($ap, $bill['company'], $amount, 0, 'balance', (int) $link->id);
                    $add($ar, $sale['company'], 0, $amount, 'balance', (int) $link->id);
                }
            } else {
                $inPeriod = fn ($d) => (string) $d['row']->invoice_date >= $from && (string) $d['row']->invoice_date <= $to;
                if (!$inPeriod($sale) || !$inPeriod($bill)) {
                    continue;   // trade of another period
                }
                $sellerNet = round(array_sum($sale['lines']['net']), 2);
                $buyerNet = round(array_sum($bill['lines']['net']), 2);
                $amount = round(min($sellerNet, $buyerNet), 2);
                $map = function (array $net, int $company) use ($home, &$resolved) {
                    $out = [];
                    foreach ($net as $acc => $v) {
                        $g = $this->groupAccount($home, $company, $acc, $resolved);
                        if (!$g) {
                            return null;
                        }
                        $out[$g] = round(($out[$g] ?? 0) + $v, 2);
                    }

                    return $out;
                };
                $sellerMapped = $map($sale['lines']['net'], $sale['company']);
                $buyerMapped = $map($bill['lines']['net'], $bill['company']);
                if ($sellerMapped === null || $buyerMapped === null || min($sellerMapped ?: [0]) < 0 || min($buyerMapped ?: [0]) < 0) {
                    $excluded[] = ['link_id' => (int) $link->id, 'pair' => $label, 'reason' => __('A net line is not mapped, or a document has a negative net line')];
                    continue;
                }
                $pairs[] = ['link_id' => (int) $link->id, 'pair' => $label, 'seller_net' => $sellerNet, 'buyer_net' => $buyerNet, 'eliminated' => $amount,
                    'difference' => round($sellerNet - $buyerNet, 2), 'stock' => $bill['lines']['stock']];
                if ($bill['lines']['stock']) {
                    $flags['unrealised_stock_profit'] = true;
                }
                if ($amount >= 0.005) {
                    foreach (self::allocate($amount, $sellerMapped) as $acc => $v) {
                        $v >= 0.005 && $add((int) $acc, $sale['company'], $v, 0, 'trade', (int) $link->id);
                    }
                    foreach (self::allocate($amount, $buyerMapped) as $acc => $v) {
                        $v >= 0.005 && $add((int) $acc, $bill['company'], 0, $v, 'trade', (int) $link->id);
                    }
                }
            }
        }
        $lines = array_values($lines);
        $fingerprint = hash('sha256', json_encode([$kind, $from, $to, $pairs, $excluded, $lines, $this->translation->mapFingerprint($home, $member),
            $links->map(fn ($l) => [$l->id, (string) $l->updated_at])->all()]));

        return ['lines' => $lines, 'pairs' => $pairs, 'excluded' => $excluded, 'flags' => $flags, 'fingerprint' => $fingerprint,
            'eliminated' => round(array_sum(array_column($pairs, 'eliminated')), 2), 'difference' => round(array_sum(array_map(fn ($p) => abs($p['difference']), $pairs)), 2)];
    }

    /** Save a draft elimination proposal; one active proposal per period, member and kind. */
    public function propose(int $home, int $member, string $kind, string $from, string $to): int
    {
        [$from, $to] = [self::day($from), self::day($to)];
        if (!in_array($kind, ['elimination_balance', 'elimination_trade'], true)) {
            throw ValidationException::withMessages(['kind' => __('Choose a balance or trade elimination.')]);
        }

        return DB::transaction(function () use ($home, $member, $kind, $from, $to) {
            $this->refuseOff($home);
            $this->assertOpen($home, $to);
            $p = $this->buildProposal($home, $member, $kind, $from, $to);
            if (count($p['lines']) < 2) {
                throw ValidationException::withMessages(['kind' => __('Nothing to eliminate for this company and period.').($p['excluded'] ? ' '.__(':n linked pairs were left out; see the list.', ['n' => count($p['excluded'])]) : '')]);
            }
            $pairKey = 'member:'.$member;
            if (DB::table('group_adjustments')->where('created_by', $home)->where('period_to', $to)->where('member_company_id', $member)->where('kind', $kind)
                ->where('pair_key', $pairKey)->where('active', true)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['kind' => __('An elimination for this company and period already exists. Discard the draft first, or cancel the posted one.')]);
            }
            $this->cleanLines($home, $p['lines']);
            try {
                $id = DB::table('group_adjustments')->insertGetId(['created_by' => $home, 'period_from' => $from, 'period_to' => $to, 'kind' => $kind,
                    'reference' => ($kind === 'elimination_balance' ? 'ELIM-BAL ' : 'ELIM-TRADE ').$to, 'reason' => __('Proposed intercompany elimination'),
                    'status' => 'draft', 'active' => true, 'member_company_id' => $member, 'pair_key' => $pairKey, 'source_fingerprint' => $p['fingerprint'],
                    'source' => json_encode(['pairs' => $p['pairs'], 'excluded' => $p['excluded'], 'flags' => $p['flags'], 'eliminated' => $p['eliminated'], 'difference' => $p['difference']]),
                    'carry_forward' => false, 'entered_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['kind' => __('An elimination for this company and period already exists. Discard the draft first, or cancel the posted one.')]);
            }
            $this->insertLines($id, $p['lines']);
            app(AuditTrail::class)->summary('group_adjustment', $home, $id, 'Elimination '.$to, 'created',
                ['kind' => $kind, 'member_company_id' => $member, 'eliminated' => $p['eliminated'], 'difference' => $p['difference'], 'excluded' => count($p['excluded'])]);

            return $id;
        });
    }

    /** Whether an elimination draft still matches its sources; marks it stale when not. */
    public function checkProposal(int $home, object $row): bool
    {
        if (!in_array($row->kind, ['elimination_balance', 'elimination_trade'], true)) {
            return true;
        }
        try {
            $p = $this->buildProposal($home, (int) $row->member_company_id, $row->kind, (string) $row->period_from, (string) $row->period_to);
            $same = $p['fingerprint'] === $row->source_fingerprint;
        } catch (ValidationException) {
            $same = false;
        }
        if (!$same && $row->status === 'draft') {
            DB::table('group_adjustments')->where('id', $row->id)->update(['status' => 'stale', 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_adjustment', $home, (int) $row->id, (string) $row->reference, 'updated', ['status' => 'stale']);
        }

        return $same;
    }

    /** Mark stale every elimination draft whose sources changed (run when the page opens). */
    public function refreshProposals(int $home): void
    {
        $members = $this->translation->members($home);
        foreach (DB::table('group_adjustments')->where('created_by', $home)->where('status', 'draft')->whereIn('kind', ['elimination_balance', 'elimination_trade'])->get() as $row) {
            if (isset($members[$row->member_company_id])) {
                $this->checkProposal($home, $row);
            }
        }
    }
}
