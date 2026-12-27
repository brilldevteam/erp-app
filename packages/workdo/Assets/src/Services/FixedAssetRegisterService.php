<?php

namespace Workdo\Assets\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;

/**
 * Fixed Asset Register (Sithari's review #6): each asset with its supplier, voucher, cost,
 * depreciation to an "as at" date and net book value, plus a check against the general ledger.
 *
 * How depreciation to the as-at date is worked out:
 * - The stored depreciation record is the anchor: accumulated depreciation as at its
 *   last_calculated_date (for Brill this is the imported Zoho register at 31 Jul 2026).
 * - Each full month after the anchor up to the as-at date adds one month (annual / 12);
 *   each full month before it takes one off. Depreciation is counted at month end, the same
 *   way it is posted to the ledger.
 * - It never goes below 0 or above cost minus salvage value.
 * - An asset with no depreciation record keeps its full cost (flagged in the report).
 * - Assets bought after the as-at date, or sold or scrapped on or before it, are left out.
 */
class FixedAssetRegisterService
{
    public function build(string $asAt): array
    {
        $asAtDate = Carbon::parse($asAt)->endOfDay();

        $assets = Asset::query()
            ->where('created_by', creatorId())
            ->when(!Auth::user()->can('manage-any-assets'), fn ($q) => $q->where('creator_id', Auth::id()))
            ->where(fn ($q) => $q->whereNull('purchase_date')->orWhere('purchase_date', '<=', $asAtDate->toDateString()))
            ->whereDoesntHave('activeDisposal', fn ($q) => $q->where('disposal_date', '<=', $asAtDate->toDateString()))
            ->with(['category:id,name', 'location:id,name', 'vendor:id,company_name'])
            ->orderBy('purchase_date')
            ->orderBy('id')
            ->get();

        $depreciations = AssetDepreciation::where('created_by', creatorId())
            ->whereIn('asset_id', $assets->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->unique('asset_id')
            ->keyBy('asset_id');

        $custodians = DB::table('asset_assignments as a')
            ->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.created_by', creatorId())
            ->whereNull('a.returned_date')
            ->whereIn('a.status', ['active', 'overdue'])
            ->whereIn('a.asset_id', $assets->pluck('id'))
            ->orderBy('a.assigned_date')
            ->pluck('u.name', 'a.asset_id');

        $rows = $assets->map(function (Asset $asset) use ($depreciations, $custodians, $asAtDate) {
            $cost = round((float) $asset->purchase_cost, 2);
            $record = $depreciations->get($asset->id);
            $accumulated = $record ? $this->accumulatedAt($record, $cost, $asAtDate) : 0.0;

            return [
                'id' => $asset->id,
                'name' => $asset->name,
                'serial_code' => $asset->serial_code,
                'category' => $asset->category?->name,
                'location' => $asset->location?->name,
                'custodian' => $custodians[$asset->id] ?? null,
                'supplier' => $asset->vendor?->company_name,
                'purchase_voucher_no' => $asset->purchase_voucher_no,
                'purchase_date' => $asset->purchase_date?->toDateString(),
                'quantity' => (int) $asset->quantity,
                'cost' => $cost,
                'method' => $record?->depreciation_method,
                'useful_life_years' => $record ? (int) $record->useful_life_years : null,
                'salvage_value' => $record ? round((float) $record->salvage_value, 2) : null,
                'annual_depreciation' => $record ? round((float) $record->annual_depreciation, 2) : null,
                'accumulated_depreciation' => $accumulated,
                'net_book_value' => round($cost - $accumulated, 2),
                'has_depreciation' => (bool) $record,
            ];
        })->values();

        $totals = [
            'count' => $rows->count(),
            'cost' => round($rows->sum('cost'), 2),
            'accumulated_depreciation' => round($rows->sum('accumulated_depreciation'), 2),
            'net_book_value' => round($rows->sum('net_book_value'), 2),
            'without_depreciation' => $rows->where('has_depreciation', false)->count(),
        ];

        return [
            'as_at' => $asAtDate->toDateString(),
            'rows' => $rows->all(),
            'totals' => $totals,
            'ledger' => $this->ledgerCheck($asAtDate, $totals['accumulated_depreciation']),
        ];
    }

    /** Accumulated depreciation as at a date; also used by the Depreciation Schedule so both agree. */
    public function accumulatedAt(AssetDepreciation $record, float $cost, Carbon $asAt): float
    {
        $limit = max($cost - (float) $record->salvage_value, 0);
        $monthly = (float) $record->annual_depreciation / 12;
        $start = $record->depreciation_start_date ? Carbon::parse($record->depreciation_start_date) : null;

        if ($start && $asAt->lt($start->copy()->endOfMonth()->startOfDay())) {
            return 0.0;
        }

        // Straight line with a saved figure: roll that figure forward or back month by month.
        if ($record->depreciation_method === 'straight_line' && $record->last_calculated_date) {
            $anchorDate = Carbon::parse($record->last_calculated_date);
            if ($start && $anchorDate->lt($start)) {
                $anchorDate = $start->copy()->subMonthNoOverflow()->endOfMonth();
            }
            $value = (float) $record->accumulated_depreciation + $monthly * $this->monthEndsBetween($anchorDate, $asAt);

            return round(min(max($value, 0), $limit), 2);
        }

        // Other methods (the yearly charge falls each year) or no saved date: build the schedule from the start month.
        return $start ? $this->scheduleAt($record, $cost, $start, $asAt, $limit) : 0.0;
    }

    /** Accumulated depreciation from the start month to the as-at date, one twelfth of each year's charge per month end. */
    private function scheduleAt(AssetDepreciation $record, float $cost, Carbon $start, Carbon $asAt, float $limit): float
    {
        $life = max((int) $record->useful_life_years, 1);
        $salvage = (float) $record->salvage_value;
        $months = min($this->monthEndsBetween($start->copy()->startOfMonth()->subDay(), $asAt), $life * 12 * 3);
        $sumOfYears = $life * ($life + 1) / 2;

        $accumulated = 0.0;
        $yearCharge = 0.0;
        for ($m = 1; $m <= $months && $accumulated < $limit; $m++) {
            $year = intdiv($m - 1, 12) + 1;
            if (($m - 1) % 12 === 0) {
                $yearCharge = match ($record->depreciation_method) {
                    'declining_balance' => max(($cost - $accumulated) * 2 / $life, 0),
                    'sum_of_years' => $year <= $life ? ($cost - $salvage) * ($life - $year + 1) / $sumOfYears : 0,
                    default => ($cost - $salvage) / $life,
                };
            }
            $accumulated += $yearCharge / 12;
        }

        return round(min(max($accumulated, 0), $limit), 2);
    }

    /** Signed number of month ends passed going from $from to $to (negative when $to is earlier). */
    private function monthEndsBetween(Carbon $from, Carbon $to): int
    {
        $index = fn (Carbon $date) => $date->year * 12 + $date->month - ($date->isSameDay($date->copy()->endOfMonth()) ? 0 : 1);

        return $index($to) - $index($from);
    }

    /**
     * Accumulated depreciation in the general ledger on the as-at date, from the company's
     * accumulated depreciation accounts (posted journals only), so a gap is visible, not hidden.
     */
    private function ledgerCheck(Carbon $asAt, float $registerTotal): ?array
    {
        // The ledger is company wide, so compare only when the register covers every asset.
        if (!Auth::user()->can('manage-any-assets') || !Module_is_active('Account') || !Schema::hasTable('chart_of_accounts')) {
            return null;
        }

        $accounts = DB::table('chart_of_accounts')
            ->where('created_by', creatorId())
            ->where(function ($q) {
                $q->where('account_name', 'like', '%accumulated dep%')
                    ->orWhere('account_name', 'like', '%acc. dep%')
                    ->orWhere('account_name', 'like', '%acc dep%');
            })
            ->orderBy('account_code')
            ->get(['id', 'account_code', 'account_name']);

        if ($accounts->isEmpty()) {
            return ['accounts' => [], 'balance' => null, 'difference' => null];
        }

        $balances = DB::table('journal_entry_items as i')
            ->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', creatorId())
            ->where('j.status', 'posted')
            ->where('j.journal_date', '<=', $asAt->toDateString())
            ->whereIn('i.account_id', $accounts->pluck('id'))
            ->groupBy('i.account_id')
            ->selectRaw('i.account_id, SUM(i.credit_amount) - SUM(i.debit_amount) as balance')
            ->pluck('balance', 'account_id');

        $list = $accounts->map(fn ($account) => [
            'account_code' => $account->account_code,
            'account_name' => $account->account_name,
            'balance' => round((float) ($balances[$account->id] ?? 0), 2),
        ])->values();
        $balance = round($list->sum('balance'), 2);

        return [
            'accounts' => $list->all(),
            'balance' => $balance,
            'difference' => round($registerTotal - $balance, 2),
        ];
    }
}
