<?php

namespace Workdo\Assets\Services;

use App\Services\Audit\AuditTrail;
use App\Support\ProvisionalFeatures;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\CostCentres;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;

/**
 * Finance phase 2, stage C5 (Shakir #38): monthly depreciation journals, PROVISIONAL. G2 adds what is needed to
 * switch it on safely (docs/plans/finance-g2-depreciation-activation-plan.md).
 *
 * Rule (Odoo depreciation board / Zoho asset depreciation): one journal per asset and month,
 * Dr the category's depreciation expense account (with the asset's cost centre), Cr its accumulated depreciation
 * account. The month's amount is the register's accumulated depreciation at the month end minus at the previous
 * month end, so the journals always agree with the Fixed Asset Register. Never before the company's start month
 * (the Zoho history already holds the depreciation before it), never twice (one active posting per asset and month),
 * never in a closed month, never after a disposal, never for a future month.
 *
 * G2:
 * - The server lets this switch alone be unlocked (FINANCE_PROVISIONAL_ALLOW=depreciation_posting_enabled).
 * - A month posts as a whole or not at all, and each posting row keeps the inputs it was posted with.
 * - A posted month can be reversed: in the same month while it is open, or by a correcting journal in a chosen open
 *   month when it is closed. The original journal stays posted; the posting row keeps its history.
 * - checks() compares the register with the ledger per accumulated depreciation account at the day before the start
 *   month, finds the last month the ledger already holds depreciation (Zoho or manual journals), and lists missing
 *   data. Any difference or overlap blocks switching on and posting.
 */
class DepreciationPosting
{
    public const SWITCH = 'depreciation_posting_enabled';

    public const START = 'depreciation_start_month';

    public const REVERSAL = 'asset_depreciation_reversal';

    private const TABLE = 'asset_depreciation_postings';

    private const MONTHS_LISTED = 36;

    public function __construct(private FixedAssetRegisterService $register) {}

    public static function enabled(?int $company = null): bool
    {
        return ProvisionalFeatures::on(self::SWITCH, $company ?? (int) creatorId());
    }

    /** Whether the server lets this switch be used at all (global lock or the allow-list). */
    public static function serverAllowed(): bool
    {
        return ProvisionalFeatures::keyAllowed(self::SWITCH);
    }

    public static function startMonth(?int $company = null): ?string
    {
        $value = (string) company_setting(self::START, $company ?? (int) creatorId());

        return preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) ? $value : null;
    }

    /** The latest month with an active (not reversed) posting for this asset, or null. */
    public static function postedThrough(int $assetId): ?string
    {
        return DB::table(self::TABLE)->where('asset_id', $assetId)->whereNull('reversed_at')->max('month');
    }

    /** Why an asset's cost, category, cost centre or depreciation terms cannot change now, or null when they can. */
    public static function editBlockMessage(int $assetId): ?string
    {
        $month = self::postedThrough($assetId);

        return $month ? __('Depreciation is posted for this asset up to :month. Reverse the posted months first, then change it.', ['month' => $month]) : null;
    }

    /** Whether any posting (active or reversed) refers to the asset; such an asset is never deleted. */
    public static function hasHistory(int $assetId): bool
    {
        return DB::table(self::TABLE)->where('asset_id', $assetId)->exists();
    }

    /** One row per asset for $month (YYYY-MM): amount, inputs, accounts, cost centre and status ('ready' or the reason it is not). */
    public function preview(string $month): array
    {
        return $this->rowsFor($month, $this->context((int) creatorId()));
    }

    /** Post every 'ready' row of $month in one transaction. Returns [posted count, total]. */
    public function post(string $month): array
    {
        abort_unless(self::enabled(), 403, self::serverAllowed() ? __('Depreciation posting is switched off for this company.') : ProvisionalFeatures::lockedMessage());
        $company = (int) creatorId();
        if ($blockers = $this->checks()['blockers']) {
            throw new DomainException($blockers[0]);
        }

        return DB::transaction(function () use ($month, $company) {
            $ids = collect($this->preview($month))->where('status', 'ready')->pluck('asset_id')->all();
            if ($ids === []) {
                return [0, 0.0];
            }
            // A second request for the same month waits here, then finds the month posted.
            Asset::whereIn('id', $ids)->where('created_by', $company)->orderBy('id')->lockForUpdate()->get();
            $date = Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->toDateString();
            app(PeriodLock::class)->assertOpen($company, $date);

            $count = 0;
            $total = 0.0;
            foreach ($this->preview($month) as $row) {
                if ($row['status'] !== 'ready') {
                    continue;
                }
                $description = __('Depreciation :month - :asset', ['month' => $month, 'asset' => $row['asset']]);
                $journal = JournalEntry::create([
                    'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => 'asset_depreciation', 'reference_id' => $row['asset_id'],
                    'description' => $description, 'total_debit' => $row['amount'], 'total_credit' => $row['amount'], 'status' => 'posted',
                    'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                $centre = CostCentres::forLine((int) $row['expense_account_id'], $row['cost_centre_id'] ? (int) $row['cost_centre_id'] : null);
                JournalEntryItem::create([
                    'journal_entry_id' => $journal->id, 'account_id' => $row['expense_account_id'], 'cost_centre_id' => $centre,
                    'description' => $description, 'debit_amount' => $row['amount'], 'credit_amount' => 0, 'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                JournalEntryItem::create([
                    'journal_entry_id' => $journal->id, 'account_id' => $row['accumulated_account_id'],
                    'description' => $description, 'debit_amount' => 0, 'credit_amount' => $row['amount'], 'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                DB::table(self::TABLE)->insert([
                    'created_by' => $company, 'asset_id' => $row['asset_id'], 'month' => $month, 'depreciation_id' => $row['depreciation_id'],
                    'cost' => $row['cost'], 'category_id' => $row['category_id'], 'cost_centre_id' => $centre,
                    'expense_account_id' => $row['expense_account_id'], 'accumulated_account_id' => $row['accumulated_account_id'],
                    'amount' => $row['amount'], 'journal_entry_id' => $journal->id, 'creator_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                app(JournalService::class)->updateAccountBalances($journal);
                $count++;
                $total += $row['amount'];
            }
            if ($count > 0) {
                app(AuditTrail::class)->summary('depreciation_posting', $company, 0, $month, 'posted', ['month' => $month, 'assets' => $count, 'amount' => round($total, 2)]);
            }

            return [$count, round($total, 2)];
        });
    }

    /**
     * Reverse every active posting of $month. Open month: the reversal is dated the month's last day, so the month's
     * P&L returns to zero. Closed month: a correcting journal on $date (an open day after the month); the closed
     * month is left as it is. The original journals stay posted. Returns [count, total, date].
     */
    public function reverse(string $month, string $reason, ?string $date = null): array
    {
        abort_unless(self::enabled(), 403, self::serverAllowed() ? __('Depreciation posting is switched off for this company.') : ProvisionalFeatures::lockedMessage());
        $company = (int) creatorId();
        $monthEnd = Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->toDateString();

        return DB::transaction(function () use ($month, $reason, $date, $company, $monthEnd) {
            $rows = DB::table(self::TABLE)->where('created_by', $company)->where('month', $month)->whereNull('reversed_at')->orderBy('id')->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new DomainException(__('Nothing is posted for :month.', ['month' => $month]));
            }
            $later = DB::table(self::TABLE)->where('created_by', $company)->whereIn('asset_id', $rows->pluck('asset_id'))
                ->whereNull('reversed_at')->where('month', '>', $month)->max('month');
            if ($later) {
                throw new DomainException(__(':later is also posted for these assets. Reverse the latest month first.', ['later' => $later]));
            }

            $lock = app(PeriodLock::class);
            if ($lock->isClosed($company, $monthEnd)) {
                if (!$date) {
                    throw new DomainException(__(':month is closed. Choose an open date after it for the correcting journal.', ['month' => $month]));
                }
                $date = Carbon::parse($date)->toDateString();
                if ($date <= $monthEnd) {
                    throw new DomainException(__('The correcting journal must be dated after :date.', ['date' => $monthEnd]));
                }
                $lock->assertOpen($company, $date);
            } else {
                $date = $monthEnd;
            }

            $names = Asset::whereIn('id', $rows->pluck('asset_id'))->pluck('name', 'id');
            $total = 0.0;
            foreach ($rows as $row) {
                $original = JournalEntry::where('created_by', $company)->with('items')->findOrFail($row->journal_entry_id);
                $description = __('Reversal of depreciation :month - :asset', ['month' => $month, 'asset' => $names[$row->asset_id] ?? '#'.$row->asset_id]);
                $journal = JournalEntry::create([
                    'journal_date' => $date, 'entry_type' => 'automatic', 'reference_type' => self::REVERSAL, 'reference_id' => $row->asset_id,
                    'reversal_of_id' => $original->id, 'description' => $description, 'total_debit' => $row->amount, 'total_credit' => $row->amount,
                    'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
                ]);
                foreach ($original->items as $item) {
                    JournalEntryItem::create([
                        'journal_entry_id' => $journal->id, 'account_id' => $item->account_id, 'cost_centre_id' => $item->cost_centre_id, 'project_id' => $item->project_id,
                        'description' => $description, 'debit_amount' => $item->credit_amount, 'credit_amount' => $item->debit_amount,
                        'creator_id' => Auth::id(), 'created_by' => $company,
                    ]);
                }
                app(JournalService::class)->updateAccountBalances($journal);
                DB::table(self::TABLE)->where('id', $row->id)->update([
                    'reversed_at' => now(), 'reversal_journal_id' => $journal->id, 'reversed_by' => Auth::id(), 'reversal_reason' => $reason, 'updated_at' => now(),
                ]);
                $total += (float) $row->amount;
            }
            app(AuditTrail::class)->summary('depreciation_posting', $company, 0, $month, 'reversed',
                ['month' => $month, 'assets' => $rows->count(), 'amount' => round($total, 2), 'date' => $date, 'reason' => $reason]);

            return [$rows->count(), round($total, 2), $date];
        });
    }

    /**
     * What must be true before posting: missing data, the register-to-ledger tie-out per accumulated depreciation
     * account at the day before the start month, the last month the ledger already holds depreciation, and the
     * months from the start month to now. 'blockers' lists what stops switching on and posting.
     */
    public function checks(): array
    {
        $company = (int) creatorId();
        $ctx = $this->context($company);
        $start = $ctx['start'];
        $before = $start ? Carbon::createFromFormat('Y-m-d', $start.'-01')->subDay()->startOfDay() : null;
        $today = Carbon::today()->toDateString();

        $held = $ctx['assets']->filter(fn ($a) => !($a->activeDisposal && $a->activeDisposal->disposal_date && Carbon::parse($a->activeDisposal->disposal_date)->toDateString() <= $today));
        $sample = fn (Collection $list) => ['count' => $list->count(), 'assets' => $list->take(20)->map(fn ($a) => ['id' => $a->id, 'name' => $a->name])->values()->all()];
        $missing = [
            'no_schedule' => $sample($held->filter(fn ($a) => !$ctx['records']->has($a->id))),
            'no_accounts' => $sample($held->filter(fn ($a) => !$a->category?->expense_account_id || !$a->category?->accumulated_account_id)),
            'no_cost_centre' => $sample($held->filter(fn ($a) => !$a->cost_centre_id)),
        ];

        // Accumulated accounts in use, with every category that posts to them (a shared account is checked once).
        $byAccount = $ctx['assets']->filter(fn ($a) => $a->category?->accumulated_account_id)->groupBy(fn ($a) => (int) $a->category->accumulated_account_id);
        $accountIds = $byAccount->keys()->all();
        $origin = $this->ledgerOrigin($company, $accountIds);

        $accounts = [];
        foreach ($byAccount as $accountId => $assets) {
            $register = null;
            $ledger = null;
            $disposed = 0;
            if ($before) {
                $register = 0.0;
                foreach ($assets as $asset) {
                    $disposal = $asset->activeDisposal?->disposal_date ? Carbon::parse($asset->activeDisposal->disposal_date)->toDateString() : null;
                    if ($disposal !== null && $disposal <= $before->toDateString()) {
                        $disposed++;
                        continue;
                    }
                    if ($asset->purchase_date && Carbon::parse($asset->purchase_date)->gt($before)) {
                        continue;
                    }
                    $record = $ctx['records']->get($asset->id);
                    if ($record) {
                        $register += $this->register->accumulatedAt($record, round((float) $asset->purchase_cost, 2), $before);
                    }
                }
                $register = round($register, 2);
                $ledger = $this->ledgerBalance($company, $accountId, $before->toDateString());
            }
            $accounts[] = [
                'account_id' => $accountId,
                'account' => $ctx['label']($accountId) ?? '#'.$accountId,
                'categories' => $assets->pluck('category.name')->unique()->values()->all(),
                'assets' => $assets->count(),
                'disposed_before' => $disposed,
                'register' => $register,
                'ledger' => $ledger,
                'difference' => $register === null ? null : round($register - $ledger, 2),
                'last_depreciation_month' => $origin['last_by_account'][$accountId] ?? null,
                'other_entries' => $origin['other_by_account'][$accountId] ?? ['count' => 0, 'last' => null],
            ];
        }

        $months = [];
        if ($start) {
            $cursor = Carbon::createFromFormat('Y-m-d', $start.'-01');
            $end = Carbon::today()->startOfMonth();
            while ($cursor->lte($end) && count($months) < self::MONTHS_LISTED) {
                $month = $cursor->format('Y-m');
                $statuses = collect($this->rowsFor($month, $ctx))->countBy('status')->all();
                $months[] = ['month' => $month, 'statuses' => $statuses,
                    'state' => match (true) {
                        ($statuses['closed_month'] ?? 0) > 0 => 'closed',
                        ($statuses['ready'] ?? 0) > 0 => 'due',
                        ($statuses['posted'] ?? 0) > 0 => 'posted',
                        default => 'nothing',
                    }];
                $cursor->addMonthNoOverflow();
            }
        }

        $blockers = [];
        if (!$start) {
            $blockers[] = __('Set the first month to post.');
        }
        foreach ($accounts as $account) {
            if ($account['difference'] !== null && abs($account['difference']) >= 0.005) {
                $blockers[] = __('The register and the ledger differ on :account by :amount at :date. Post an approved adjustment, or correct the register, until they agree.',
                    ['account' => $account['account'], 'amount' => number_format($account['difference'], 2), 'date' => $before->toDateString()]);
            }
        }
        if ($start && $origin['last_month'] && $origin['last_month'] >= $start) {
            $blockers[] = __('The ledger already holds depreciation for :month. The first month to post must be later.', ['month' => $origin['last_month']]);
        }

        return [
            'start' => $start,
            'before_date' => $before?->toDateString(),
            'missing' => $missing,
            'accounts' => $accounts,
            'last_depreciation_month' => $origin['last_month'],
            'months' => $months,
            'blockers' => $blockers,
        ];
    }

    /** Everything a month's rows need, loaded once. */
    private function context(int $company): array
    {
        $assets = Asset::where('created_by', $company)->with(['category', 'activeDisposal'])->orderBy('id')->get();
        $records = AssetDepreciation::where('created_by', $company)->whereIn('asset_id', $assets->pluck('id'))
            ->orderByDesc('id')->get()->unique('asset_id')->keyBy('asset_id');
        $accounts = ChartOfAccount::where('created_by', $company)->get(['id', 'account_code', 'account_name'])->keyBy('id');
        $posted = DB::table(self::TABLE)->where('created_by', $company)->whereNull('reversed_at')->get(['asset_id', 'month', 'journal_entry_id'])
            ->groupBy('month')->map(fn ($rows) => $rows->pluck('journal_entry_id', 'asset_id'));

        return [
            'company' => $company,
            'start' => self::startMonth($company),
            'assets' => $assets,
            'records' => $records,
            'accounts' => $accounts,
            'posted' => $posted,
            'label' => fn ($id) => $id && isset($accounts[$id]) ? $accounts[$id]->account_code.' - '.$accounts[$id]->account_name : null,
        ];
    }

    private function rowsFor(string $month, array $ctx): array
    {
        $monthEnd = Carbon::createFromFormat('Y-m-d', $month.'-01')->endOfMonth()->startOfDay();
        $previousEnd = $monthEnd->copy()->startOfMonth()->subDay();
        $closed = app(PeriodLock::class)->isClosed($ctx['company'], $monthEnd->toDateString());
        $posted = $ctx['posted']->get($month, collect());
        $accounts = $ctx['accounts'];

        $rows = [];
        foreach ($ctx['assets'] as $asset) {
            $record = $ctx['records']->get($asset->id);
            $cost = round((float) $asset->purchase_cost, 2);
            $amount = $record ? round($this->register->accumulatedAt($record, $cost, $monthEnd) - $this->register->accumulatedAt($record, $cost, $previousEnd), 2) : 0.0;
            $expense = $asset->category?->expense_account_id;
            $accumulated = $asset->category?->accumulated_account_id;
            $disposal = $asset->activeDisposal;
            $status = match (true) {
                isset($posted[$asset->id]) => 'posted',
                !$record => 'no_schedule',
                $disposal && $disposal->disposal_date && Carbon::parse($disposal->disposal_date)->lt($monthEnd->copy()->startOfMonth()) => 'disposed',
                $amount <= 0 => 'nothing_due',
                !$expense || !$accumulated || !isset($accounts[$expense]) || !isset($accounts[$accumulated]) => 'missing_accounts',
                $ctx['start'] === null || $month < $ctx['start'] => 'before_start',
                $monthEnd->gt(Carbon::today()->endOfMonth()) => 'future',
                $closed => 'closed_month',
                default => 'ready',
            };
            $rows[] = [
                'asset_id' => $asset->id, 'asset' => $asset->name, 'serial_code' => $asset->serial_code,
                'category_id' => $asset->category_id, 'category' => $asset->category?->name,
                'depreciation_id' => $record?->id, 'cost' => $cost,
                'cost_centre_id' => $asset->cost_centre_id, 'amount' => $amount,
                'expense_account_id' => $expense, 'expense_account' => $ctx['label']($expense),
                'accumulated_account_id' => $accumulated, 'accumulated_account' => $ctx['label']($accumulated),
                'status' => $status, 'journal_entry_id' => $posted[$asset->id] ?? null,
            ];
        }

        return $rows;
    }

    /** Credit-positive balance of an account on $date: its opening balance plus posted journal lines. */
    private function ledgerBalance(int $company, int $accountId, string $date): float
    {
        $account = DB::table('chart_of_accounts')->where('created_by', $company)->where('id', $accountId)->first(['opening_balance', 'normal_balance']);
        $opening = (float) ($account->opening_balance ?? 0);
        $opening = ($account->normal_balance ?? 'credit') === 'debit' ? -$opening : $opening;
        $lines = (float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')->where('j.journal_date', '<=', $date)->where('i.account_id', $accountId)
            ->selectRaw('COALESCE(SUM(i.credit_amount) - SUM(i.debit_amount), 0) as balance')->value('balance');

        return round($opening + $lines, 2);
    }

    /**
     * Ledger lines on the accumulated accounts that are not this module's postings: depreciation-origin credits
     * (Zoho or manual journals whose description names depreciation) give the last month already depreciated; the
     * rest are listed as entries to review.
     */
    private function ledgerOrigin(int $company, array $accountIds): array
    {
        $result = ['last_month' => null, 'last_by_account' => [], 'other_by_account' => []];
        if ($accountIds === []) {
            return $result;
        }
        $lines = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', $company)->where('j.status', 'posted')->whereIn('i.account_id', $accountIds)
            ->where(fn ($q) => $q->whereNull('j.reference_type')->orWhereNotIn('j.reference_type', ['asset_depreciation', self::REVERSAL]))
            ->get(['i.account_id', 'i.credit_amount', 'i.description as line_description', 'j.description', 'j.journal_date']);
        foreach ($lines as $line) {
            $account = (int) $line->account_id;
            $month = substr((string) $line->journal_date, 0, 7);
            $named = stripos((string) $line->description, 'depr') !== false || stripos((string) $line->line_description, 'depr') !== false;
            if ($named && (float) $line->credit_amount > 0) {
                $result['last_by_account'][$account] = max($result['last_by_account'][$account] ?? '', $month);
                $result['last_month'] = max($result['last_month'] ?? '', $month);
            } else {
                $other = $result['other_by_account'][$account] ?? ['count' => 0, 'last' => null];
                $other['count']++;
                $other['last'] = max($other['last'] ?? '', substr((string) $line->journal_date, 0, 10));
                $result['other_by_account'][$account] = $other;
            }
        }

        return $result;
    }
}
