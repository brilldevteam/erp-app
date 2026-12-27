<?php

namespace Workdo\DoubleEntry\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;

/**
 * Finance phase 2 E2b (PROVISIONAL, Shakir #8 part 1): account mapping and the reconciliation check (plan 15, 15.10).
 * Read-only for every company's books: maps, rates, openings and closes live in their own tables.
 *
 * Access (every call, and again inside write transactions): the server lock, group reporting switched on, the
 * `group_translation` key on, the user's permission, and the member readable now: selected on the Group Reporting
 * page AND holding an active grant to the home company. A revoke hides the member and everything stored for it.
 *
 * Opening basis: posted journals only. chart_of_accounts.opening_balance is never added; a member that has one is
 * shown with the difference and marked Partial.
 */
class GroupTranslation
{
    public const KEY = 'group_translation';
    public const CTA_ACCOUNT = 'group_translation_cta_account';

    public function __construct(private GroupReporting $group)
    {
    }

    public static function ready(): bool
    {
        return Schema::hasTable('group_translation_closes');
    }

    /** Switched on for the home company: server lock, group reporting and the translation key. */
    public static function on(?int $home = null): bool
    {
        $home ??= (int) creatorId();

        return self::ready() && GroupReporting::enabled($home) && ProvisionalFeatures::on(self::KEY, $home);
    }

    /** Members readable now: selected, with an active grant to the home company, not the home company itself. [id => name] */
    public function members(int $home): array
    {
        if (!self::on($home)) {
            return [];
        }
        $available = $this->group->available($home);
        $out = [];
        foreach (GroupReporting::selection($home) as $id) {
            if ($id !== $home && isset($available[$id])) {
                $out[$id] = $available[$id];
            }
        }

        return $out;
    }

    /** The member's name, or 404 when it is not readable now. */
    public function member(int $home, int $member): string
    {
        $members = $this->members($home);
        abort_unless(isset($members[$member]), 404);

        return $members[$member];
    }

    /** Reportable accounts of a company with their category and whether another account names them as parent. [id => row] */
    public function accounts(int $company): array
    {
        $parents = DB::table('chart_of_accounts')->where('created_by', $company)->whereNotNull('parent_account_id')
            ->distinct()->pluck('parent_account_id')->map(fn ($v) => (int) $v)->flip()->all();
        $rows = DB::table('chart_of_accounts as a')->leftJoin('account_types as t', 't.id', '=', 'a.account_type_id')
            ->leftJoin('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', $company)->whereRaw(ChartOfAccount::reportableSql('a'))
            ->orderBy('a.account_code')->orderBy('a.id')
            ->get(['a.id', 'a.account_code', 'a.account_name', 'a.normal_balance', 'a.opening_balance', 'a.is_active', 'k.type as category']);
        $out = [];
        $mask = app(\Workdo\DoubleEntry\Services\FinanceReports\BankNameMask::class);
        foreach ($rows as $r) {
            $opening = (float) $r->opening_balance;
            $out[(int) $r->id] = [
                'id' => (int) $r->id, 'code' => (string) $r->account_code, 'name' => GroupReporting::safeAccountName($company, (int) $r->id, (string) $r->account_name, $mask),
                'category' => $r->category ? (string) $r->category : null, 'active' => (bool) $r->is_active,
                'parent' => isset($parents[(int) $r->id]),
                'chart_opening' => round($r->normal_balance === 'credit' ? -$opening : $opening, 2),
            ];
        }

        return $out;
    }

    /** Signed (debit +) balance per account id from posted journals up to $to (all accounts, including ones outside the chart list). */
    public function balances(int $company, string $to, ?string $from = null, bool $withoutYearEnd = false): array
    {
        $q = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')->where('j.journal_date', '<=', $to);
        if ($from !== null) {
            $q->where('j.journal_date', '>=', $from);
        }
        if ($withoutYearEnd) {
            $q->where(fn ($w) => $w->whereNull('j.reference_type')->orWhere('j.reference_type', '!=', 'year_end_close'));
        }

        return $q->groupBy('i.account_id')->selectRaw('i.account_id, ROUND(SUM(i.debit_amount) - SUM(i.credit_amount), 2) as net')
            ->pluck('net', 'i.account_id')->map(fn ($v) => (float) $v)->all();
    }

    /**
     * How each member account maps to a group account now.
     * [member_account_id => ['group_account_id' => ?int, 'source' => manual|auto|unmapped|excluded, 'reason' => ?string]]
     */
    public function resolve(int $home, int $member, ?array $homeAccounts = null, ?array $memberAccounts = null): array
    {
        $homeAccounts ??= $this->accounts($home);
        $memberAccounts ??= $this->accounts($member);
        $byCode = [];
        foreach ($homeAccounts as $a) {
            if (!$a['parent']) {
                $byCode[$a['code']][] = $a['id'];
            }
        }
        $manual = DB::table('group_account_maps')->where('created_by', $home)->where('member_company_id', $member)
            ->pluck('group_account_id', 'member_account_id')->map(fn ($v) => (int) $v)->all();

        $out = [];
        foreach ($memberAccounts as $id => $a) {
            if ($a['category'] === null) {
                $out[$id] = ['group_account_id' => null, 'source' => 'excluded', 'reason' => __('No account category')];
                continue;
            }
            if ($a['parent']) {
                $out[$id] = ['group_account_id' => null, 'source' => 'excluded', 'reason' => __('Parent account (its sub-accounts are mapped)')];
                continue;
            }
            if (isset($manual[$id])) {
                $g = $homeAccounts[$manual[$id]] ?? null;
                $out[$id] = $g && !$g['parent'] && $g['category'] === $a['category']
                    ? ['group_account_id' => $g['id'], 'source' => 'manual', 'reason' => null]
                    : ['group_account_id' => null, 'source' => 'unmapped', 'reason' => __('The saved map is no longer valid (group account missing, a parent or in another category)')];
                continue;
            }
            $match = $byCode[$a['code']] ?? [];
            if (count($match) > 1) {
                $out[$id] = ['group_account_id' => null, 'source' => 'unmapped', 'reason' => __('The group chart has this code more than once')];
            } elseif (count($match) === 1 && $homeAccounts[$match[0]]['category'] === $a['category']) {
                $out[$id] = ['group_account_id' => $match[0], 'source' => 'auto', 'reason' => null];
            } elseif (count($match) === 1) {
                $out[$id] = ['group_account_id' => null, 'source' => 'unmapped', 'reason' => __('Same code in the group chart but a different category')];
            } else {
                $out[$id] = ['group_account_id' => null, 'source' => 'unmapped', 'reason' => __('No group account with the same code')];
            }
        }

        return $out;
    }

    /** A fingerprint of the current resolved maps, kept on a close so a later map change marks it stale. */
    public function mapFingerprint(int $home, int $member): string
    {
        $pairs = array_map(fn ($r) => $r['group_account_id'], $this->resolve($home, $member));
        ksort($pairs);

        return md5(json_encode($pairs));
    }

    /**
     * The maps page data and the reconciliation check of one member as of a date (journals-only basis).
     * Every account with a balance is listed as mapped (manual or auto), unmapped or excluded; journal lines on an
     * account outside the member's chart list are an excluded line of their own. Mapped + unmapped + excluded is
     * checked against the full trial balance computed separately from all posted lines.
     */
    public function mapping(int $home, int $member, string $asOf): array
    {
        $homeAccounts = $this->accounts($home);
        $memberAccounts = $this->accounts($member);
        $resolved = $this->resolve($home, $member, $homeAccounts, $memberAccounts);
        $balances = $this->balances($member, $asOf);

        $rows = [];
        $totals = ['mapped' => 0.0, 'unmapped' => 0.0, 'excluded' => 0.0];
        $debitListed = 0.0;
        foreach ($memberAccounts as $id => $a) {
            $r = $resolved[$id];
            $balance = round((float) ($balances[$id] ?? 0), 2);
            $g = $r['group_account_id'] ? $homeAccounts[$r['group_account_id']] : null;
            $bucket = in_array($r['source'], ['manual', 'auto'], true) ? 'mapped' : $r['source'];
            $totals[$bucket] += $balance;
            $debitListed += max($balance, 0);
            $rows[] = ['id' => $id, 'code' => $a['code'], 'name' => $a['name'], 'category' => $a['category'], 'active' => $a['active'],
                'balance' => $balance, 'chart_opening' => $a['chart_opening'], 'source' => $r['source'], 'reason' => $r['reason'],
                'group_account_id' => $g['id'] ?? null, 'group_account' => $g ? $g['code'].' - '.$g['name'] : null];
            unset($balances[$id]);
        }
        // Lines on accounts that are not in the member's chart list (another company's account or a deleted one).
        $outside = 0.0;
        foreach ($balances as $value) {
            $outside += (float) $value;
            $debitListed += max((float) $value, 0);
        }
        $totals['excluded'] += $outside;
        $fullDebit = round(array_sum(array_map(fn ($v) => max((float) $v, 0), $this->balances($member, $asOf))), 2);
        $chartOpening = round(array_sum(array_column($rows, 'chart_opening')), 2);

        return [
            'rows' => $rows,
            'outside' => round($outside, 2),
            'totals' => array_map(fn ($v) => round($v, 2), $totals),
            'check' => [
                'listed_debit' => round($debitListed, 2), 'full_debit' => $fullDebit, 'gap' => round($debitListed - $fullDebit, 2),
                'net' => round(array_sum($totals), 2),
            ],
            'chart_opening' => $chartOpening,
            'unmapped_with_balance' => count(array_filter($rows, fn ($r) => $r['source'] === 'unmapped' && abs($r['balance']) >= 0.01)),
            'excluded_with_balance' => count(array_filter($rows, fn ($r) => $r['source'] === 'excluded' && abs($r['balance']) >= 0.01)) + (abs($outside) >= 0.01 ? 1 : 0),
            'group_accounts' => array_values(array_map(fn ($a) => ['id' => $a['id'], 'code' => $a['code'], 'name' => $a['name'], 'category' => $a['category']],
                array_filter($homeAccounts, fn ($a) => !$a['parent'] && $a['category'] !== null))),
            'duplicate_codes' => array_values(array_keys(array_filter(array_count_values(array_map(fn ($a) => $a['code'], array_filter($homeAccounts, fn ($a) => !$a['parent']))), fn ($n) => $n > 1))),
        ];
    }

    /** Set (or clear with null) the manual map of one member account. Rechecked inside the transaction. */
    public function setMap(int $home, int $member, int $memberAccountId, ?int $groupAccountId): void
    {
        DB::transaction(function () use ($home, $member, $memberAccountId, $groupAccountId) {
            $this->member($home, $member);
            $memberAccounts = $this->accounts($member);
            $a = $memberAccounts[$memberAccountId] ?? null;
            if (!$a) {
                throw ValidationException::withMessages(['member_account_id' => __('The selected account is not available.')]);
            }
            $existing = DB::table('group_account_maps')->where('created_by', $home)->where('member_company_id', $member)
                ->where('member_account_id', $memberAccountId)->lockForUpdate()->first();
            if ($groupAccountId === null) {
                if ($existing) {
                    DB::table('group_account_maps')->where('id', $existing->id)->delete();
                    app(AuditTrail::class)->summary('group_account_map', $home, (int) $existing->id, $a['code'], 'deleted',
                        ['member_company_id' => $member, 'member_account' => $a['code'], 'old_group_account_id' => (int) $existing->group_account_id]);
                }

                return;
            }
            $g = $this->accounts($home)[$groupAccountId] ?? null;
            if (!$g) {
                throw ValidationException::withMessages(['group_account_id' => __('The selected group account is not available.')]);
            }
            if ($g['parent']) {
                throw ValidationException::withMessages(['group_account_id' => __('A parent account cannot receive figures. Choose one of its sub-accounts.')]);
            }
            if ($a['parent'] || $a['category'] === null) {
                throw ValidationException::withMessages(['member_account_id' => __('This account cannot be mapped (a parent account or no category).')]);
            }
            if ($g['category'] !== $a['category']) {
                throw ValidationException::withMessages(['group_account_id' => __('The group account must be in the same category as the member account.')]);
            }
            if ($existing) {
                DB::table('group_account_maps')->where('id', $existing->id)->update(['group_account_id' => $groupAccountId, 'set_by' => Auth::id(), 'updated_at' => now()]);
                $id = (int) $existing->id;
            } else {
                $id = DB::table('group_account_maps')->insertGetId(['created_by' => $home, 'member_company_id' => $member, 'member_account_id' => $memberAccountId,
                    'group_account_id' => $groupAccountId, 'set_by' => Auth::id(), 'created_at' => now(), 'updated_at' => now()]);
            }
            app(AuditTrail::class)->summary('group_account_map', $home, $id, $a['code'], $existing ? 'changed' : 'created', [
                'member_company_id' => $member, 'member_account' => $a['code'], 'group_account' => $g['code'],
                'old_group_account_id' => $existing ? (int) $existing->group_account_id : null,
            ]);
        });
    }

    // ---------------------------------------------------------------- rates (E2b-2)

    public const RATE_TYPES = ['closing', 'average', 'spot'];

    /** The member and group currencies; refused when either is missing or they are the same (no rate is needed then). */
    private function currencies(int $home, int $member): array
    {
        $memberCurrency = GroupReporting::currency($member);
        $groupCurrency = GroupReporting::currency($home);
        if ($memberCurrency === null || $groupCurrency === null) {
            throw ValidationException::withMessages(['rate' => __('Both companies need a currency before a rate can be entered.')]);
        }
        if ($memberCurrency === $groupCurrency) {
            throw ValidationException::withMessages(['rate' => __('This company keeps its books in the group currency, so no rate is needed.')]);
        }

        return [$memberCurrency, $groupCurrency];
    }

    /** Enter a draft rate. A new version of the same type and period supersedes the approved one only when approved. */
    public function enterRate(int $home, int $member, string $type, string $from, ?string $to, float $rate, string $source): int
    {
        return DB::transaction(function () use ($home, $member, $type, $from, $to, $rate, $source) {
            $this->member($home, $member);
            [$memberCurrency, $groupCurrency] = $this->currencies($home, $member);
            if (!in_array($type, self::RATE_TYPES, true)) {
                throw ValidationException::withMessages(['rate_type' => __('Choose closing, average or spot.')]);
            }
            $to = $type === 'average' ? ($to ?? '') : $from;
            if ($type === 'average' && ($to === '' || $to < $from)) {
                throw ValidationException::withMessages(['date_to' => __('The average-rate period must end on or after it starts.')]);
            }
            if ($rate <= 0) {
                throw ValidationException::withMessages(['rate' => __('The rate must be more than zero.')]);
            }
            if ($type === 'average') {
                $overlap = DB::table('group_translation_rates')->where('created_by', $home)->where('member_company_id', $member)->where('rate_type', 'average')
                    ->whereIn('status', ['draft', 'approved'])->where('date_from', '<=', $to)->where('date_to', '>=', $from)
                    ->where(fn ($q) => $q->where('date_from', '!=', $from)->orWhere('date_to', '!=', $to))->exists();
                if ($overlap) {
                    throw ValidationException::withMessages(['date_from' => __('This period overlaps another average-rate period of this company.')]);
                }
            }
            $key = fn ($q) => $q->where('created_by', $home)->where('member_company_id', $member)->where('rate_type', $type)->where('date_from', $from)->where('date_to', $to);
            if (DB::table('group_translation_rates')->where($key)->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['rate' => __('A draft rate for this period is already waiting for approval.')]);
            }
            $current = DB::table('group_translation_rates')->where($key)->where('active', true)->lockForUpdate()->first();
            $version = (int) DB::table('group_translation_rates')->where($key)->max('version') + 1;
            $id = DB::table('group_translation_rates')->insertGetId([
                'created_by' => $home, 'member_company_id' => $member, 'rate_type' => $type, 'date_from' => $from, 'date_to' => $to,
                'rate' => $rate, 'member_currency' => $memberCurrency, 'group_currency' => $groupCurrency, 'source' => $source, 'version' => $version,
                'status' => 'draft', 'active' => null, 'entered_by' => Auth::id(), 'supersedes_id' => $current->id ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            app(AuditTrail::class)->summary('group_translation_rate', $home, $id, strtoupper($memberCurrency).'/'.$groupCurrency.' '.$type.' '.$from, 'created',
                ['member_company_id' => $member, 'rate' => $rate, 'date_to' => $to, 'version' => $version, 'source' => $source]);

            return $id;
        });
    }

    /** Approve a draft rate: another user, the approval right, unchanged currencies. The old approved version is superseded. */
    public function approveRate(int $home, int $member, int $rateId): void
    {
        DB::transaction(function () use ($home, $member, $rateId) {
            $this->member($home, $member);
            $row = DB::table('group_translation_rates')->where('id', $rateId)->where('created_by', $home)->where('member_company_id', $member)->lockForUpdate()->first();
            if (!$row || $row->status !== 'draft') {
                throw ValidationException::withMessages(['rate' => __('Only a draft rate can be approved.')]);
            }
            if ((int) $row->entered_by === (int) Auth::id()) {
                throw ValidationException::withMessages(['rate' => __('A rate must be approved by a different user from the one who entered it.')]);
            }
            [$memberCurrency, $groupCurrency] = $this->currencies($home, $member);
            if ($memberCurrency !== $row->member_currency || $groupCurrency !== $row->group_currency) {
                throw ValidationException::withMessages(['rate' => __('A company currency changed after this rate was entered. Enter the rate again.')]);
            }
            $old = DB::table('group_translation_rates')->where('created_by', $home)->where('member_company_id', $member)->where('rate_type', $row->rate_type)
                ->where('date_from', $row->date_from)->where('date_to', $row->date_to)->where('active', true)->lockForUpdate()->first();
            if ($old) {
                DB::table('group_translation_rates')->where('id', $old->id)->update(['status' => 'superseded', 'active' => null, 'updated_at' => now()]);
            }
            try {
                DB::table('group_translation_rates')->where('id', $rateId)->update(['status' => 'approved', 'active' => true, 'approved_by' => Auth::id(), 'approved_at' => now(), 'updated_at' => now()]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['rate' => __('Another rate for this period was approved at the same time. Reload and check.')]);
            }
            app(AuditTrail::class)->summary('group_translation_rate', $home, $rateId, strtoupper($row->member_currency).'/'.$row->group_currency.' '.$row->rate_type.' '.$row->date_from, 'approved',
                ['member_company_id' => $member, 'rate' => (float) $row->rate, 'superseded_id' => $old->id ?? null]);
        });
    }

    /** Discard a draft rate (it is kept, marked discarded). */
    public function discardRate(int $home, int $member, int $rateId): void
    {
        DB::transaction(function () use ($home, $member, $rateId) {
            $this->member($home, $member);
            $row = DB::table('group_translation_rates')->where('id', $rateId)->where('created_by', $home)->where('member_company_id', $member)->lockForUpdate()->first();
            if (!$row || $row->status !== 'draft') {
                throw ValidationException::withMessages(['rate' => __('Only a draft rate can be discarded.')]);
            }
            DB::table('group_translation_rates')->where('id', $rateId)->update(['status' => 'discarded', 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_translation_rate', $home, $rateId, $row->rate_type.' '.$row->date_from, 'deleted', ['member_company_id' => $member]);
        });
    }

    /** The approved closing or average rate for exactly this period, or null. Never falls back to 1 or another type. */
    public function rate(int $home, int $member, string $type, string $from, string $to): ?object
    {
        $q = DB::table('group_translation_rates')->where('created_by', $home)->where('member_company_id', $member)->where('rate_type', $type)->where('active', true);
        $type === 'closing' ? $q->where('date_from', $to) : $q->where('date_from', $from)->where('date_to', $to);

        return $q->first();
    }

    /** The approved spot rate on $date, else the latest earlier one in the same month (flagged as an estimate), else null. */
    public function spot(int $home, int $member, string $date): ?array
    {
        $row = DB::table('group_translation_rates')->where('created_by', $home)->where('member_company_id', $member)->where('rate_type', 'spot')->where('active', true)
            ->where('date_from', '<=', $date)->where('date_from', '>=', substr($date, 0, 7).'-01')->orderByDesc('date_from')->first();

        return $row ? ['row' => $row, 'estimate' => (string) $row->date_from !== $date] : null;
    }

    // ---------------------------------------------------------------- opening translation (E2b-2)

    /** Pseudo account id for "profit not yet moved to retained earnings" before the start date. */
    public const UNCLOSED = 0;

    /**
     * Equity accounts of the member with their own-currency balance from journals before $start, plus (id 0) the
     * income and expense balance not yet moved to retained earnings by a year-end close.
     */
    public function openingEquity(int $member, string $start): array
    {
        $balances = $this->balances($member, \Carbon\Carbon::parse($start)->subDay()->toDateString());
        $out = [];
        $unclosed = 0.0;
        foreach ($this->accounts($member) as $id => $a) {
            if ($a['category'] === 'equity' && !$a['parent']) {
                $out[$id] = ['id' => $id, 'code' => $a['code'], 'name' => $a['name'], 'own' => round((float) ($balances[$id] ?? 0), 2)];
            } elseif (in_array($a['category'], ['revenue', 'expenses'], true)) {
                $unclosed += (float) ($balances[$id] ?? 0);
            }
        }
        $out[self::UNCLOSED] = ['id' => self::UNCLOSED, 'code' => '', 'name' => __('Profit not yet moved to retained earnings'), 'own' => round($unclosed, 2)];

        return $out;
    }

    /** Enter a draft opening translation: the historical group-currency amount per equity account and the opening CTA. */
    public function enterOpening(int $home, int $member, string $start, array $groupAmounts, float $openingCta, string $source): int
    {
        return DB::transaction(function () use ($home, $member, $start, $groupAmounts, $openingCta, $source) {
            $this->member($home, $member);
            $equity = $this->openingEquity($member, $start);
            foreach (array_keys($groupAmounts) as $accountId) {
                if (!isset($equity[(int) $accountId])) {
                    throw ValidationException::withMessages(['lines' => __('Only equity accounts of this company can be given an opening amount.')]);
                }
            }
            $missing = array_filter($equity, fn ($e) => abs($e['own']) >= 0.01 && !array_key_exists($e['id'], $groupAmounts) && !array_key_exists((string) $e['id'], $groupAmounts));
            if ($missing) {
                throw ValidationException::withMessages(['lines' => __('Every equity account with a balance at the start date needs its group-currency amount.')]);
            }
            $key = fn ($q) => $q->where('created_by', $home)->where('member_company_id', $member)->where('start_date', $start);
            if (DB::table('group_translation_openings')->where($key)->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['lines' => __('A draft opening for this date is already waiting for approval.')]);
            }
            $current = DB::table('group_translation_openings')->where($key)->where('active', true)->lockForUpdate()->first();
            $id = DB::table('group_translation_openings')->insertGetId(['created_by' => $home, 'member_company_id' => $member, 'start_date' => $start,
                'opening_cta' => round($openingCta, 2), 'source' => $source, 'status' => 'draft', 'active' => null, 'entered_by' => Auth::id(),
                'supersedes_id' => $current->id ?? null, 'created_at' => now(), 'updated_at' => now()]);
            foreach ($equity as $e) {
                $amount = $groupAmounts[$e['id']] ?? $groupAmounts[(string) $e['id']] ?? null;
                if ($amount === null && abs($e['own']) < 0.01) {
                    continue;
                }
                DB::table('group_translation_opening_lines')->insert(['opening_id' => $id, 'member_account_id' => $e['id'], 'own_amount' => $e['own'],
                    'group_amount' => round((float) $amount, 2), 'created_at' => now(), 'updated_at' => now()]);
            }
            app(AuditTrail::class)->summary('group_translation_opening', $home, $id, 'Opening '.$start, 'created',
                ['member_company_id' => $member, 'opening_cta' => round($openingCta, 2), 'source' => $source]);

            return $id;
        });
    }

    public function approveOpening(int $home, int $member, int $openingId): void
    {
        DB::transaction(function () use ($home, $member, $openingId) {
            $this->member($home, $member);
            $row = DB::table('group_translation_openings')->where('id', $openingId)->where('created_by', $home)->where('member_company_id', $member)->lockForUpdate()->first();
            if (!$row || $row->status !== 'draft') {
                throw ValidationException::withMessages(['opening' => __('Only a draft opening can be approved.')]);
            }
            if ((int) $row->entered_by === (int) Auth::id()) {
                throw ValidationException::withMessages(['opening' => __('An opening must be approved by a different user from the one who entered it.')]);
            }
            // The member's own equity must still be what it was when the opening was entered.
            $equity = $this->openingEquity($member, (string) $row->start_date);
            foreach (DB::table('group_translation_opening_lines')->where('opening_id', $openingId)->get() as $line) {
                if (abs(($equity[(int) $line->member_account_id]['own'] ?? 0) - (float) $line->own_amount) >= 0.01) {
                    throw ValidationException::withMessages(['opening' => __('The company\'s equity before the start date changed after this opening was entered. Enter it again.')]);
                }
            }
            $old = DB::table('group_translation_openings')->where('created_by', $home)->where('member_company_id', $member)->where('start_date', $row->start_date)
                ->where('active', true)->lockForUpdate()->first();
            if ($old) {
                DB::table('group_translation_openings')->where('id', $old->id)->update(['status' => 'superseded', 'active' => null, 'updated_at' => now()]);
            }
            DB::table('group_translation_openings')->where('id', $openingId)->update(['status' => 'approved', 'active' => true, 'approved_by' => Auth::id(), 'approved_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_translation_opening', $home, $openingId, 'Opening '.$row->start_date, 'approved', ['member_company_id' => $member, 'superseded_id' => $old->id ?? null]);
        });
    }

    /** The rates and openings page data of one member. */
    public function setup(int $home, int $member, ?string $start = null, ?string $from = null, ?string $to = null): array
    {
        $users = fn ($ids) => DB::table('users')->whereIn('id', array_filter($ids))->pluck('name', 'id')->all();
        $rates = DB::table('group_translation_rates')->where('created_by', $home)->where('member_company_id', $member)->orderByDesc('date_to')->orderByDesc('id')->limit(300)->get();
        $openings = DB::table('group_translation_openings')->where('created_by', $home)->where('member_company_id', $member)->orderByDesc('start_date')->orderByDesc('id')->limit(50)->get();
        $names = $users(array_merge($rates->pluck('entered_by')->all(), $rates->pluck('approved_by')->all(), $openings->pluck('entered_by')->all(), $openings->pluck('approved_by')->all()));
        $lines = DB::table('group_translation_opening_lines')->whereIn('opening_id', $openings->pluck('id'))->get()->groupBy('opening_id');

        return [
            'rates' => $rates->map(fn ($r) => (array) $r + ['entered_name' => $names[$r->entered_by] ?? null, 'approved_name' => $names[$r->approved_by] ?? null])->values(),
            'openings' => $openings->map(fn ($o) => (array) $o + ['entered_name' => $names[$o->entered_by] ?? null, 'approved_name' => $names[$o->approved_by] ?? null,
                'lines' => ($lines[$o->id] ?? collect())->values()])->values(),
            'equity' => $start ? array_values($this->openingEquity($member, $start)) : [],
            'start' => $start,
            'closes' => $this->closes($home, $member),
            'period' => ['from' => $from, 'to' => $to],
            'preview' => $from && $to ? $this->translate($home, $member, $from, $to) : null,
        ];
    }

    // ---------------------------------------------------------------- translation, closes, report (E2b-3)

    /** Posted journals of the member up to a date: count, debit and credit totals, last id and last change. */
    public function journalFingerprint(int $member, string $to): array
    {
        $r = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $member)->where('j.status', 'posted')->where('j.journal_date', '<=', $to)
            ->selectRaw('COUNT(*) as n, ROUND(COALESCE(SUM(i.debit_amount), 0), 2) as dr, ROUND(COALESCE(SUM(i.credit_amount), 0), 2) as cr, MAX(j.id) as last_id, MAX(j.updated_at) as last_change')
            ->first();

        return ['n' => (int) $r->n, 'dr' => (float) $r->dr, 'cr' => (float) $r->cr, 'last_id' => (int) $r->last_id, 'last_change' => (string) $r->last_change];
    }

    /** The approved close of a member ending on $periodTo, or null. */
    private function approvedClose(int $home, int $member, string $periodTo): ?object
    {
        return DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)
            ->where('period_to', $periodTo)->where('active', true)->first();
    }

    /**
     * Why an approved close no longer matches current data ([] when it still does). Checks its journals, maps,
     * rates and the base it was built on (the close before it or the opening translation), down the chain.
     */
    public function staleReasons(int $home, object $close, int $depth = 0): array
    {
        $sources = json_decode((string) $close->sources, true) ?: [];
        $member = (int) $close->member_company_id;
        $reasons = [];
        if (($sources['journals'] ?? null) != $this->journalFingerprint($member, (string) $close->period_to)) {
            $reasons[] = __('Journals of this company up to :date changed after the close (a back-dated, reversed or reopened entry).', ['date' => $close->period_to]);
        }
        if (($sources['maps'] ?? null) !== $this->mapFingerprint($home, $member)) {
            $reasons[] = __('An account map changed after the close.');
        }
        $rateIds = array_values(array_filter($sources['rates'] ?? []));
        if ($rateIds && DB::table('group_translation_rates')->whereIn('id', $rateIds)->where('active', true)->count() !== count(array_unique($rateIds))) {
            $reasons[] = __('A rate used by the close was superseded.');
        }
        $base = $sources['base'] ?? null;
        if (($base['type'] ?? null) === 'opening') {
            if (!DB::table('group_translation_openings')->where('id', $base['id'])->where('active', true)->exists()) {
                $reasons[] = __('The opening translation it started from was superseded.');
            }
        } elseif (($base['type'] ?? null) === 'close') {
            $prior = DB::table('group_translation_closes')->where('id', $base['id'])->first();
            if (!$prior || !$prior->active) {
                $reasons[] = __('The close before it was superseded.');
            } elseif ($depth < 60 && $this->staleReasons($home, $prior, $depth + 1)) {
                $reasons[] = __('The close before it is stale.');
            }
        }

        return $reasons;
    }

    /**
     * Translate one member for one period. Read-only. Returns the rows, the totals, the carry for the next period,
     * the sources it used and the reasons it is Partial ([] when complete). CTA is calculated only when complete.
     */
    public function translate(int $home, int $member, string $from, string $to): array
    {
        $this->member($home, $member);   // switch, selection and an active member-to-home grant, checked here as well as in callers
        $homeAccounts = $this->accounts($home);
        $memberAccounts = $this->accounts($member);
        $resolved = $this->resolve($home, $member, $homeAccounts, $memberAccounts);
        $memberCurrency = GroupReporting::currency($member);
        $groupCurrency = GroupReporting::currency($home);
        $same = $memberCurrency !== null && $memberCurrency === $groupCurrency;
        $reasons = [];
        if ($memberCurrency === null || $groupCurrency === null) {
            $reasons[] = __('A company currency is not set.');
        }

        $rateIds = [];
        $closing = $same ? null : $this->rate($home, $member, 'closing', $from, $to);
        $average = $same ? null : $this->rate($home, $member, 'average', $from, $to);
        $cr = $same ? 1.0 : ($closing ? (float) $closing->rate : null);
        $ar = $same ? 1.0 : ($average ? (float) $average->rate : null);
        if (!$same && !$closing) {
            $reasons[] = __('No approved closing rate dated :date.', ['date' => $to]);
        }
        if (!$same && !$average) {
            $reasons[] = __('No approved average rate for :from to :to.', ['from' => $from, 'to' => $to]);
        }
        $rateIds[] = $closing->id ?? null;
        $rateIds[] = $average->id ?? null;

        // Base: the approved close of the period just before, else an approved opening translation on the start date.
        $prevEnd = \Carbon\Carbon::parse($from)->subDay()->toDateString();
        $openEquity = [];
        $openOwn = [];
        $openUnclosed = null;
        $openCta = null;
        $base = null;
        $baseClose = $this->approvedClose($home, $member, $prevEnd);
        if ($baseClose) {
            $base = ['type' => 'close', 'id' => (int) $baseClose->id];
            if ($stale = $this->staleReasons($home, $baseClose)) {
                $reasons[] = __('The close of the period before is stale: :why', ['why' => implode(' ', $stale)]);
            }
            $carry = (json_decode((string) $baseClose->sources, true) ?: [])['carry'] ?? [];
            foreach ($carry['equity'] ?? [] as $accountId => $values) {
                $openEquity[(int) $accountId] = (float) $values['group'];
                $openOwn[(int) $accountId] = (float) $values['own'];
            }
            $openUnclosed = (float) ($carry['unclosed_group'] ?? 0);
            $openOwn[self::UNCLOSED] = (float) ($carry['unclosed_own'] ?? 0);
            $openCta = (float) $baseClose->closing_cta;
        } elseif ($opening = DB::table('group_translation_openings')->where('created_by', $home)->where('member_company_id', $member)->where('start_date', $from)->where('active', true)->first()) {
            $base = ['type' => 'opening', 'id' => (int) $opening->id];
            $openUnclosed = 0.0;   // an opening needs a line for unclosed profit only when it is not zero
            foreach (DB::table('group_translation_opening_lines')->where('opening_id', $opening->id)->get() as $line) {
                if ((int) $line->member_account_id === self::UNCLOSED) {
                    $openUnclosed = (float) $line->group_amount;
                } else {
                    $openEquity[(int) $line->member_account_id] = (float) $line->group_amount;
                }
                $openOwn[(int) $line->member_account_id] = (float) $line->own_amount;
            }
            $openCta = (float) $opening->opening_cta;
        } elseif ($same) {
            // A member in the group currency needs no translated opening: its own figures are the group figures.
            $base = ['type' => 'same_currency'];
            $openCta = 0.0;
        } else {
            $reasons[] = __('No opening: there is no approved close for the period ending :date and no approved opening translation starting :from.', ['date' => $prevEnd, 'from' => $from]);
        }

        $balances = $this->balances($member, $to);
        $before = $this->balances($member, $prevEnd);
        $movement = $this->balances($member, $to, $from, true);
        $yearEnd = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $member)->where('j.status', 'posted')->where('j.reference_type', 'year_end_close')->whereBetween('j.journal_date', [$from, $to])
            ->groupBy('i.account_id')->selectRaw('i.account_id, ROUND(SUM(i.debit_amount) - SUM(i.credit_amount), 2) as net')->pluck('net', 'i.account_id')->map(fn ($v) => (float) $v)->all();
        $equityMoves = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $member)->where('j.status', 'posted')->whereBetween('j.journal_date', [$from, $to])
            ->where(fn ($w) => $w->whereNull('j.reference_type')->orWhere('j.reference_type', '!=', 'year_end_close'))
            ->whereIn('i.account_id', array_keys(array_filter($memberAccounts, fn ($a) => $a['category'] === 'equity')) ?: [0])
            ->groupBy('i.account_id', 'j.journal_date')->orderBy('j.journal_date')
            ->selectRaw('i.account_id, j.journal_date as date, ROUND(SUM(i.debit_amount) - SUM(i.credit_amount), 2) as net')->get();

        $rows = [];
        $unrounded = 0.0;
        $rounded = 0.0;
        $incomplete = 0;
        $add = function (array $row, ?float $groupUnrounded) use (&$rows, &$unrounded, &$rounded) {
            if ($groupUnrounded !== null) {
                $row['group'] = round($groupUnrounded + 0.0, 2);
                $unrounded += $groupUnrounded;
                $rounded += $row['group'];
            } else {
                $row['group'] = null;
            }
            $rows[] = $row;
        };
        $label = fn (int $id) => ($g = $resolved[$id]['group_account_id'] ?? null) ? $homeAccounts[$g]['code'].' - '.$homeAccounts[$g]['name'] : null;
        $mapped = fn (int $id) => in_array($resolved[$id]['source'] ?? null, ['manual', 'auto'], true);

        // Balance sheet (closing rate) and income and expenses (average rate).
        $profitOwn = 0.0;
        $profitGroup = 0.0;
        foreach ($memberAccounts as $id => $a) {
            $cat = $a['category'];
            if ($cat === 'equity') {
                continue;
            }
            [$own, $type, $rate] = in_array($cat, ['revenue', 'expenses'], true) ? [(float) ($movement[$id] ?? 0), 'average', $ar] : [(float) ($balances[$id] ?? 0), 'closing', $cr];
            if (abs($own) < 0.005) {
                continue;
            }
            $row = ['account_id' => $id, 'code' => $a['code'], 'name' => $a['name'], 'category' => $cat ?? 'none', 'group_account_id' => $resolved[$id]['group_account_id'],
                'group_account' => $label($id), 'own' => round($own, 2), 'rate_type' => $type, 'rate' => $rate, 'status' => $resolved[$id]['source']];
            if (!$mapped($id) || $rate === null || $cat === null) {
                $incomplete++;
                $add($row + ['note' => $resolved[$id]['reason'] ?? __('No rate')], null);
                continue;
            }
            $g = $own * $rate;
            if (in_array($cat, ['revenue', 'expenses'], true)) {
                $profitOwn += $own;
                $profitGroup += $g;
            }
            $add($row, $g);
        }
        // Lines on accounts outside the member's chart list.
        foreach ($balances as $id => $value) {
            if (!isset($memberAccounts[$id]) && abs((float) $value) >= 0.005) {
                $incomplete++;
                $add(['account_id' => (int) $id, 'code' => '?', 'name' => __('Account outside this company\'s chart'), 'category' => 'none', 'group_account_id' => null,
                    'group_account' => null, 'own' => round((float) $value, 2), 'rate_type' => null, 'rate' => null, 'status' => 'excluded'], null);
            }
        }

        // Profit of earlier periods not yet moved to retained earnings, carried at the group amounts it was translated at.
        $unclosedOwnBefore = 0.0;
        foreach ($memberAccounts as $id => $a) {
            if (in_array($a['category'], ['revenue', 'expenses'], true)) {
                $unclosedOwnBefore += (float) ($before[$id] ?? 0);
            }
        }
        $unclosedOwnBefore = round($unclosedOwnBefore, 2);
        if ($same) {
            $openUnclosed ??= $unclosedOwnBefore;
        }
        if ($base && $base['type'] !== 'same_currency' && abs(($openOwn[self::UNCLOSED] ?? 0) - $unclosedOwnBefore) >= 0.01) {
            $reasons[] = __('Profit not yet closed before :date has changed since the opening was set.', ['date' => $from]);
        }
        if (abs($unclosedOwnBefore) >= 0.005 || abs((float) $openUnclosed) >= 0.005) {
            $add(['account_id' => self::UNCLOSED, 'code' => '', 'name' => __('Profit of earlier periods not yet moved to retained earnings'), 'category' => 'equity',
                'group_account_id' => null, 'group_account' => __('Retained earnings (group)'), 'own' => $unclosedOwnBefore, 'rate_type' => 'historical', 'rate' => null, 'status' => 'carried'],
                $openUnclosed);
            if ($openUnclosed === null) {
                $incomplete++;
            }
        }

        // Year-end close in the period: translated profit (earlier unclosed + this period) moves to retained earnings.
        $yearEndPl = 0.0;
        $yearEndEquity = [];
        foreach ($yearEnd as $id => $value) {
            $cat = $memberAccounts[$id]['category'] ?? null;
            if (in_array($cat, ['revenue', 'expenses'], true)) {
                $yearEndPl += $value;
            } elseif ($cat === 'equity') {
                $yearEndEquity[$id] = $value;
            }
        }
        $transferGroup = 0.0;
        if ($yearEnd) {
            $transferOwn = array_sum($yearEndEquity);
            if (abs($transferOwn - ($unclosedOwnBefore + $profitOwn)) >= 0.01) {
                $reasons[] = __('The year-end close moved :moved to retained earnings, but the profit not yet closed is :profit.', ['moved' => round($transferOwn, 2), 'profit' => round($unclosedOwnBefore + $profitOwn, 2)]);
            }
            $transferGroup = $openUnclosed === null ? 0.0 : ($openUnclosed + $profitGroup);
            $add(['account_id' => null, 'code' => '', 'name' => __('Year-end close: income and expenses cleared'), 'category' => 'bridge', 'group_account_id' => null,
                'group_account' => null, 'own' => round($yearEndPl, 2), 'rate_type' => 'bridge', 'rate' => null, 'status' => 'bridge'], -$transferGroup);
        }

        // Equity accounts: opening at historical group amounts, movements at the spot rate of their date.
        $carryEquity = [];
        foreach ($memberAccounts as $id => $a) {
            if ($a['category'] !== 'equity') {
                continue;
            }
            if ($a['parent']) {
                if (abs((float) ($balances[$id] ?? 0)) >= 0.005) {
                    $incomplete++;
                    $add(['account_id' => $id, 'code' => $a['code'], 'name' => $a['name'], 'category' => 'equity', 'group_account_id' => null, 'group_account' => null,
                        'own' => round((float) $balances[$id], 2), 'rate_type' => 'historical', 'rate' => null, 'status' => 'excluded', 'note' => $resolved[$id]['reason'] ?? null], null);
                }
                continue;
            }
            $ownBefore = round((float) ($before[$id] ?? 0), 2);
            $ownClose = round((float) ($balances[$id] ?? 0), 2);
            if (abs($ownBefore) < 0.005 && abs($ownClose) < 0.005 && !isset($yearEndEquity[$id])) {
                continue;
            }
            $note = [];
            $group = $same ? $ownBefore : ($openEquity[$id] ?? null);
            if ($group === null && abs($ownBefore) >= 0.005) {
                $note[] = __('No historical opening amount');
            } elseif (!$same && $base && abs(($openOwn[$id] ?? 0) - $ownBefore) >= 0.01) {
                $note[] = __('Own balance before the period changed since the opening was set');
                $reasons[] = __('Equity of :code before :date changed since the opening was set.', ['code' => $a['code'], 'date' => $from]);
            }
            $group ??= 0.0;
            $estimates = [];
            foreach ($equityMoves->where('account_id', $id) as $m) {
                if ($same) {
                    $group += (float) $m->net;
                    continue;
                }
                $spot = $this->spot($home, $member, (string) $m->date);
                if (!$spot) {
                    $note[] = __('No spot rate for :date', ['date' => $m->date]);
                    continue;
                }
                $rateIds[] = $spot['row']->id;
                if ($spot['estimate']) {
                    $estimates[] = __('estimate (rate of :date)', ['date' => $spot['row']->date_from]);
                }
                $group += (float) $m->net * (float) $spot['row']->rate;
            }
            if (isset($yearEndEquity[$id]) && abs(array_sum($yearEndEquity)) >= 0.005) {
                $group += $transferGroup * ($yearEndEquity[$id] / array_sum($yearEndEquity));
            }
            $row = ['account_id' => $id, 'code' => $a['code'], 'name' => $a['name'], 'category' => 'equity', 'group_account_id' => $resolved[$id]['group_account_id'],
                'group_account' => $label($id), 'own' => $ownClose, 'rate_type' => 'historical', 'rate' => null, 'status' => $resolved[$id]['source'],
                'note' => implode('; ', array_merge($note, array_unique($estimates))) ?: null];
            if ($note || !$mapped($id)) {
                $incomplete++;
                $add($row, null);
                continue;
            }
            $carryEquity[$id] = ['own' => $ownClose, 'group' => round($group, 2)];
            $add($row, $group);
        }

        if ($incomplete > 0) {
            $reasons[] = trans_choice(':count line is not translated (not mapped, excluded, or missing a rate or opening).|:count lines are not translated (not mapped, excluded, or missing a rate or opening).', $incomplete, ['count' => $incomplete]);
        }
        $chartOpening = round(array_sum(array_column($memberAccounts, 'chart_opening')), 2);
        if (abs($chartOpening) >= 0.01) {
            $reasons[] = __('Chart of accounts opening balances of :amount are not in journals and are not translated.', ['amount' => $chartOpening]);
        }

        $complete = $reasons === [];
        $closingCta = $complete ? round(-$unrounded, 2) : null;
        $rounding = $complete ? round(-($rounded + $closingCta), 2) : null;
        $openCta = $openCta === null ? null : round($openCta, 2);

        return [
            'member' => $member, 'from' => $from, 'to' => $to, 'currency' => $memberCurrency, 'group_currency' => $groupCurrency, 'same_currency' => $same,
            'closing_rate' => $cr, 'average_rate' => $ar, 'rows' => $rows, 'complete' => $complete, 'reasons' => array_values(array_unique($reasons)),
            'profit_own' => round($profitOwn, 2), 'profit_group' => round($profitGroup, 2),
            'opening_cta' => $openCta, 'closing_cta' => $closingCta, 'cta_movement' => $complete && $openCta !== null ? round($closingCta - $openCta, 2) : null,
            'rounding' => $rounding, 'translated_total' => round($rounded, 2),
            'carry' => ['equity' => $carryEquity, 'unclosed_group' => $yearEnd ? 0.0 : round((float) $openUnclosed + $profitGroup, 2),
                'unclosed_own' => $yearEnd ? 0.0 : round($unclosedOwnBefore + $profitOwn, 2)],
            'sources' => ['journals' => $this->journalFingerprint($member, $to), 'maps' => $this->mapFingerprint($home, $member),
                'rates' => array_values(array_unique(array_filter($rateIds))), 'base' => $base],
        ];
    }

    /** E2c group period lock: no translation close on or before the closed group date. */
    private function assertGroupOpen(int $home, string $date): void
    {
        if (Schema::hasTable('group_period_locks')) {
            $through = DB::table('group_period_locks')->where('created_by', $home)->orderByDesc('id')->value('closed_through');
            if ($through !== null && \Carbon\Carbon::parse($date)->toDateString() <= (string) $through) {
                throw ValidationException::withMessages(['close' => __('The group period up to :date is closed. Reopen it first.', ['date' => $through])]);
            }
        }
    }

    /** Prepare a draft close of a complete member translation (entered by one user, approved by another). */
    public function prepareClose(int $home, int $member, string $from, string $to): int
    {
        return DB::transaction(function () use ($home, $member, $from, $to) {
            $this->member($home, $member);
            if (DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)->where('period_to', '>', $to)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['close' => __('A later period is already closed. Restate from the earliest changed period instead.')]);
            }
            if (DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)->where('period_to', $to)->where('status', 'draft')->exists()) {
                throw ValidationException::withMessages(['close' => __('A draft close for this period is already waiting for approval.')]);
            }
            $this->assertGroupOpen($home, $to);
            $t = $this->translate($home, $member, $from, $to);
            if (!$t['complete']) {
                throw ValidationException::withMessages(['close' => __('The translation is Partial, so it cannot be closed: :why', ['why' => implode(' ', $t['reasons'])])]);
            }
            $current = $this->approvedClose($home, $member, $to);
            $id = DB::table('group_translation_closes')->insertGetId([
                'created_by' => $home, 'member_company_id' => $member, 'period_from' => $from, 'period_to' => $to, 'status' => 'draft', 'active' => null,
                'sources' => json_encode($t['sources'] + ['carry' => $t['carry']]), 'profit_group' => $t['profit_group'],
                'equity_group' => round(array_sum(array_column($t['carry']['equity'], 'group')), 2), 'opening_cta' => $t['opening_cta'] ?? 0,
                'closing_cta' => $t['closing_cta'], 'cta_movement' => $t['cta_movement'] ?? 0, 'rounding' => $t['rounding'],
                'entered_by' => Auth::id(), 'supersedes_id' => $current->id ?? null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($t['rows'] as $r) {
                if (!is_int($r['account_id'] ?? null) || $r['account_id'] === self::UNCLOSED) {
                    continue;
                }
                DB::table('group_translation_close_lines')->insert(['close_id' => $id, 'member_account_id' => $r['account_id'], 'group_account_id' => $r['group_account_id'],
                    'category' => $r['category'], 'own_amount' => $r['own'], 'rate_type' => $r['rate_type'], 'rate_id' => null, 'rate' => $r['rate'],
                    'group_amount' => $r['group'], 'created_at' => now(), 'updated_at' => now()]);
            }
            app(AuditTrail::class)->summary('group_translation_close', $home, $id, 'Close '.$to, 'created',
                ['member_company_id' => $member, 'period_from' => $from, 'closing_cta' => $t['closing_cta'], 'profit_group' => $t['profit_group']]);

            return $id;
        });
    }

    /** Approve a draft close: another user, the approval right, and the translation still the same as when prepared. */
    public function approveClose(int $home, int $member, int $closeId): void
    {
        DB::transaction(function () use ($home, $member, $closeId) {
            $this->member($home, $member);
            $row = DB::table('group_translation_closes')->where('id', $closeId)->where('created_by', $home)->where('member_company_id', $member)->lockForUpdate()->first();
            if (!$row || $row->status !== 'draft') {
                throw ValidationException::withMessages(['close' => __('Only a draft close can be approved.')]);
            }
            if ((int) $row->entered_by === (int) Auth::id()) {
                throw ValidationException::withMessages(['close' => __('A close must be approved by a different user from the one who prepared it.')]);
            }
            $this->assertGroupOpen($home, (string) $row->period_to);
            if (DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)->where('period_to', '>', $row->period_to)->where('active', true)->exists()) {
                throw ValidationException::withMessages(['close' => __('A later period is already closed. Restate from the earliest changed period instead.')]);
            }
            $t = $this->translate($home, $member, (string) $row->period_from, (string) $row->period_to);
            $saved = json_decode((string) $row->sources, true) ?: [];
            if (!$t['complete'] || $t['closing_cta'] != (float) $row->closing_cta || $t['sources']['journals'] != ($saved['journals'] ?? null)
                || $t['sources']['maps'] !== ($saved['maps'] ?? null) || $t['sources']['base'] != ($saved['base'] ?? null)) {
                throw ValidationException::withMessages(['close' => __('The figures changed after this close was prepared. Prepare it again.')]);
            }
            $old = $this->approvedClose($home, $member, (string) $row->period_to);
            if ($old) {
                DB::table('group_translation_closes')->where('id', $old->id)->update(['status' => 'superseded', 'active' => null, 'updated_at' => now()]);
            }
            DB::table('group_translation_closes')->where('id', $closeId)->update(['status' => 'approved', 'active' => true, 'approved_by' => Auth::id(), 'approved_at' => now(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('group_translation_close', $home, $closeId, 'Close '.$row->period_to, 'approved', ['member_company_id' => $member, 'superseded_id' => $old->id ?? null]);
        });
    }

    /** Closes of one member with their stale reasons. */
    public function closes(int $home, int $member): array
    {
        return DB::table('group_translation_closes')->where('created_by', $home)->where('member_company_id', $member)->orderByDesc('period_to')->orderByDesc('id')->limit(60)->get()
            ->map(fn ($c) => ['id' => (int) $c->id, 'period_from' => (string) $c->period_from, 'period_to' => (string) $c->period_to, 'status' => $c->status,
                'entered_by' => (int) $c->entered_by, 'closing_cta' => (float) $c->closing_cta, 'cta_movement' => (float) $c->cta_movement, 'profit_group' => (float) $c->profit_group,
                'stale' => $c->active ? $this->staleReasons($home, $c) : []])->all();
    }

    /** Finance report "Translated Trial Balance by Company (Provisional)". */
    public function report(array $filters): array
    {
        $home = (int) creatorId();
        $from = $filters['from_date'];
        $to = $filters['to_date'];
        $columns = [
            ['key' => 'account', 'label' => __('Account'), 'type' => 'text'],
            ['key' => 'group_account', 'label' => __('Group account'), 'type' => 'text'],
            ['key' => 'own', 'label' => __('Own currency'), 'type' => 'money'],
            ['key' => 'rate_type', 'label' => __('Rate used'), 'type' => 'text'],
            ['key' => 'rate', 'label' => __('Rate'), 'type' => 'text'],
            ['key' => 'group', 'label' => __('Group currency'), 'type' => 'money'],
            ['key' => 'note', 'label' => __('Note'), 'type' => 'text'],
        ];
        $notes = [
            __('Provisional (Shakir #8): read-only. Nothing is posted and no company\'s books change. Eliminations are not made here.'),
            __('Assets and liabilities use the closing rate, income and expenses the average rate of the period, equity its historical group amount plus each movement at the spot rate of its date.'),
            __('Figures come from posted journals only. Chart of accounts opening balances are not added; a company that has them is Partial.'),
            __('The translation adjustment (CTA) balances each complete company. The cent rounding is shown on its own line. A Partial company has no CTA and is not ready for the group statements.'),
        ];
        if (!self::on($home)) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('Group translation is switched off for this company.')]];
        }
        if (!Auth::user()?->can('manage-group-reporting')) {
            return ['columns' => $columns, 'rows' => [], 'summary' => [], 'notes' => [__('You do not have the right to see the group report.')]];
        }
        $rateTypes = ['closing' => __('closing'), 'average' => __('average'), 'historical' => __('historical'), 'bridge' => __('year-end close')];
        $rows = [];
        $partial = 0;
        foreach ($this->members($home) as $member => $name) {
            $t = $this->translate($home, (int) $member, $from, $to);
            $partial += $t['complete'] ? 0 : 1;
            $rows[] = ['account' => $name.' ('.($t['currency'] ?? '?').' to '.($t['group_currency'] ?? '?').')'.($t['complete'] ? '' : ' - '.__('Partial')), '_style' => 'section'];
            foreach ($t['rows'] as $r) {
                $rows[] = ['account' => trim($r['code'].' '.$r['name']), 'group_account' => $r['group_account'] ?? __('Not mapped'), 'own' => $r['own'],
                    'rate_type' => $rateTypes[$r['rate_type']] ?? '', 'rate' => $r['rate'] !== null ? number_format((float) $r['rate'], 6) : '', 'group' => $r['group'],
                    'note' => $r['note'] ?? null, '_style' => $r['group'] === null ? 'warning' : null];
            }
            $rows[] = ['account' => __('Translated total before the adjustment'), 'group' => $t['translated_total'], '_style' => 'subtotal'];
            if ($t['complete']) {
                $rows[] = ['account' => __('Translation adjustment (CTA) at the start'), 'group' => $t['opening_cta']];
                $rows[] = ['account' => __('Translation adjustment (CTA) movement in the period'), 'group' => $t['cta_movement']];
                $rows[] = ['account' => __('Translation adjustment (CTA) at the end'), 'group' => $t['closing_cta'], '_style' => 'subtotal'];
                $rows[] = ['account' => __('Translation rounding'), 'group' => $t['rounding']];
                $rows[] = ['account' => __('Check: translated total + CTA + rounding (0 when it balances)'), 'group' => round($t['translated_total'] + $t['closing_cta'] + $t['rounding'], 2), '_style' => 'total'];
            } else {
                foreach ($t['reasons'] as $why) {
                    $rows[] = ['account' => __('Partial: :why', ['why' => $why]), '_style' => 'warning'];
                }
            }
        }

        return [
            'columns' => $columns, 'rows' => $rows, 'notes' => $notes,
            'summary' => [
                ['label' => __('Group companies shown'), 'value' => count($this->members($home)), 'type' => 'number'],
                ['label' => __('Companies that are Partial'), 'value' => $partial, 'type' => 'number', 'warning' => $partial > 0],
            ],
        ];
    }
}
