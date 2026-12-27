<?php

namespace Workdo\ProductService\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\ModuleLock;
use Workdo\Account\Services\PeriodLock;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;

/**
 * Finance phase 2 E1c (PROVISIONAL): opening valuation of the stock that is not yet in the cost history (plan section
 * 13.5). A snapshot is taken today: per warehouse, stock on hand less the net quantity already in the history. Each line
 * needs a confirmed cost (with its basis) or an explicit Unknown. Approval rechecks every line under the product locks
 * and writes ordinary inflow layers; one approved snapshot is active per company. An optional difference journal ties
 * the history's known value to GL 1200 when no line is Unknown. `readiness()` lists what must hold before costing can
 * become authoritative (E1d).
 */
class StockOpening
{
    /** Company setting: account for a genuine opening difference against GL 1200. */
    public const OPENING_ACCOUNT = 'inventory_costing_opening_account';

    public function __construct(private StockCosting $costing)
    {
    }

    /** A new draft snapshot of today's stock outside the cost history, with cost hints. */
    public function create(int $company): object
    {
        $this->assertOn($company);
        if (DB::table('stock_opening_snapshots')->where('created_by', $company)->where('status', 'approved')->exists()) {
            throw ValidationException::withMessages(['snapshot' => __('An opening valuation is already approved for this company.')]);
        }

        return DB::transaction(function () use ($company) {
            $id = DB::table('stock_opening_snapshots')->insertGetId([
                'created_by' => $company, 'snapshot_date' => now()->toDateString(), 'cutoff_at' => now(), 'status' => 'draft',
                'creator_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $hints = [];
            foreach ($this->gaps($company) as $gap) {
                $hints[$gap['product_id']] ??= $this->hint($company, $gap['product_id']);
                DB::table('stock_opening_snapshot_lines')->insert([
                    'snapshot_id' => $id, 'product_id' => $gap['product_id'], 'warehouse_id' => $gap['warehouse_id'], 'quantity' => $gap['quantity'],
                    'suggested_cost' => $hints[$gap['product_id']]['cost'], 'suggested_basis' => $hints[$gap['product_id']]['basis'],
                    'confirmed' => false, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            app(AuditTrail::class)->summary('inventory_opening', $company, $id, 'Opening valuation '.$id, 'created', ['lines' => DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $id)->count()]);

            return DB::table('stock_opening_snapshots')->find($id);
        });
    }

    /**
     * Saves confirmed costs. $lines: line id => ['cost' => float|null, 'basis' => string, 'unknown' => bool]. A line is
     * confirmed when it has a cost and a basis, or is marked Unknown.
     */
    public function confirm(int $company, int $snapshotId, array $lines): void
    {
        $snapshot = $this->draft($company, $snapshotId);
        DB::transaction(function () use ($snapshot, $lines) {
            foreach ($lines as $lineId => $line) {
                $row = DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot->id)->where('id', (int) $lineId)->first();
                if (!$row) {
                    throw ValidationException::withMessages(['lines' => __('A line does not belong to this opening valuation.')]);
                }
                $unknown = (bool) ($line['unknown'] ?? false);
                $cost = $unknown || ($line['cost'] ?? '') === '' || $line['cost'] === null ? null : (float) $line['cost'];
                $basis = trim((string) ($line['basis'] ?? ''));
                if (!$unknown && ($cost === null || $cost < 0 || $basis === '')) {
                    throw ValidationException::withMessages(['lines' => __('Enter a cost of 0 or more and its basis, or mark the line Unknown.')]);
                }
                DB::table('stock_opening_snapshot_lines')->where('id', $row->id)->update([
                    'cost' => $unknown ? null : round($cost, 6), 'basis' => $unknown ? __('Unknown') : mb_substr($basis, 0, 120),
                    'confirmed' => true, 'updated_at' => now(),
                ]);
            }
        });
    }

    /** Explicit user action: every unconfirmed line with a hint takes the hint and its basis. */
    public function useSuggestions(int $company, int $snapshotId): int
    {
        $snapshot = $this->draft($company, $snapshotId);

        return DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot->id)->where('confirmed', false)->whereNotNull('suggested_cost')
            ->update(['cost' => DB::raw('suggested_cost'), 'basis' => DB::raw('suggested_basis'), 'confirmed' => true, 'updated_at' => now()]);
    }

    /** Explicit user action: every line still unconfirmed is marked Unknown. */
    public function markRestUnknown(int $company, int $snapshotId): int
    {
        $snapshot = $this->draft($company, $snapshotId);

        return DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot->id)->where('confirmed', false)
            ->update(['cost' => null, 'basis' => __('Unknown'), 'confirmed' => true, 'updated_at' => now()]);
    }

    /** Approves: every line rechecked under the product locks, then written as inflow layers dated today. */
    public function approve(int $company, int $snapshotId): object
    {
        $this->assertOn($company);
        $snapshot = $this->draft($company, $snapshotId);
        if (StockCountPolicy::separateApprover($company) && (int) $snapshot->creator_id === (int) Auth::id()) {
            throw ValidationException::withMessages(['snapshot' => __('A different user must approve the opening valuation.')]);
        }

        try {
            return DB::transaction(function () use ($company, $snapshot) {
                $locked = DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->lockForUpdate()->first();
                if ($locked->status !== 'draft') {
                    throw ValidationException::withMessages(['snapshot' => __('Only a draft opening valuation can be approved.')]);
                }
                $lines = DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshot->id)->orderBy('product_id')->orderBy('warehouse_id')->get();
                if ($lines->contains(fn ($l) => !$l->confirmed)) {
                    throw ValidationException::withMessages(['snapshot' => __('Confirm a cost or mark Unknown on every line first.')]);
                }
                if ($lines->contains(fn ($l) => (float) $l->quantity < 0)) {
                    throw ValidationException::withMessages(['snapshot' => __('A warehouse has more in the cost history than in stock. Find the missing movement first.')]);
                }
                DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->update(['status' => 'approved', 'active' => true, 'approver_id' => Auth::id(),
                    'approved_at' => now(), 'updated_at' => now()]);
                $current = collect($this->gaps($company, true))->keyBy(fn ($g) => $g['product_id'].':'.$g['warehouse_id']);
                foreach ($lines as $line) {
                    $now = (float) ($current[$line->product_id.':'.$line->warehouse_id]['quantity'] ?? 0);
                    if (abs($now - (float) $line->quantity) > 0.00001) {
                        throw ValidationException::withMessages(['snapshot' => __('Stock moved since this snapshot was taken. Take a new snapshot.')]);
                    }
                    $this->costing->in($company, (int) $line->product_id, (int) $line->warehouse_id, (float) $line->quantity,
                        $line->cost === null ? null : (float) $line->cost, 'opening_snapshot', (int) $snapshot->id, 'p'.$line->product_id.':w'.$line->warehouse_id,
                        now()->toDateString(), 'in', 'Opening valuation ('.$line->basis.')');
                }
                if ($current->keys()->diff($lines->map(fn ($l) => $l->product_id.':'.$l->warehouse_id))->isNotEmpty()) {
                    throw ValidationException::withMessages(['snapshot' => __('Stock moved since this snapshot was taken. Take a new snapshot.')]);
                }
                app(AuditTrail::class)->summary('inventory_opening', $company, $snapshot->id, 'Opening valuation '.$snapshot->id, 'approved', $this->totals($snapshot->id));

                return DB::table('stock_opening_snapshots')->find($snapshot->id);
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['snapshot' => __('An opening valuation is already approved for this company.')]);
        }
    }

    /** Cancels a snapshot: a draft at any time; an approved one only while nothing depends on its layers. */
    public function cancel(int $company, int $snapshotId, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => __('Give a reason for cancelling.')]);
        }
        DB::transaction(function () use ($company, $snapshotId, $reason) {
            $snapshot = DB::table('stock_opening_snapshots')->where('created_by', $company)->where('id', $snapshotId)->lockForUpdate()->first() ?? abort(404);
            if ($snapshot->status === 'cancelled') {
                throw ValidationException::withMessages(['cancel_reason' => __('This opening valuation is already cancelled.')]);
            }
            if ($snapshot->status === 'approved') {
                if ($snapshot->journal_id) {
                    throw ValidationException::withMessages(['cancel_reason' => __('Its difference journal is posted. Reverse that journal first.')]);
                }
                $layers = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', 'opening_snapshot')->where('source_id', $snapshot->id)
                    ->whereNull('compensated_at')->get();
                $used = DB::table('stock_layer_consumptions')->whereIn('in_layer_id', $layers->pluck('id'))->whereNull('reversed_at')->exists();
                $later = DB::table('stock_valuation_layers')->where('created_by', $company)->whereIn('product_id', $layers->pluck('product_id'))
                    ->where('id', '>', (int) $layers->max('id'))->exists();
                if ($used || $later) {
                    throw ValidationException::withMessages(['cancel_reason' => __('Stock has moved since the opening valuation, so it cannot be cancelled.')]);
                }
                $this->costing->reverseSource($company, 'opening_snapshot', $snapshot->id, now()->toDateString(), 'Opening valuation cancelled: '.$reason);
            }
            DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->update(['status' => 'cancelled', 'active' => null, 'cancel_reason' => mb_substr($reason, 0, 500),
                'cancelled_at' => now(), 'cancelled_by' => Auth::id(), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('inventory_opening', $company, $snapshot->id, 'Opening valuation '.$snapshot->id, 'cancelled', ['reason' => $reason]);
        });
    }

    /**
     * Tie-out with GL 1200 on the trial-balance basis (journals plus chart opening, as LedgerHelper). Known value only;
     * Unknown units make the valuation incomplete.
     */
    public function tieOut(int $company): array
    {
        $known = round((float) DB::table('stock_costing_products')->where('created_by', $company)->sum('known_value'), 2);
        $unknown = round((float) DB::table('stock_costing_products')->where('created_by', $company)->sum('unknown_quantity'), 4);
        $ledger = app(LedgerHelper::class);
        $inventory = $ledger->accountByCode('1200');
        $gl = $inventory ? round((float) ($ledger->balancesAsOf(now()->toDateString())[$inventory['id']] ?? 0), 2) : null;

        return ['known_value' => $known, 'unknown_units' => $unknown, 'gl_1200' => $gl, 'difference' => $gl === null ? null : round($known - $gl, 2), 'complete' => $unknown <= 0.00001];
    }

    /** Posts the opening difference (history known value less GL 1200) to the approved account. Refused while anything is Unknown. */
    public function postDifference(int $company, int $snapshotId, string $reason): object
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['journal_reason' => __('Explain the difference before posting it.')]);
        }
        $this->assertOn($company);
        $today = now()->toDateString();
        app(PeriodLock::class)->assertOpen($company, $today);
        app(ModuleLock::class)->assertOpen($company, ['inventory', 'journals'], $today);
        $accountId = (int) (company_setting(self::OPENING_ACCOUNT, $company) ?: 0);
        $account = $accountId ? ChartOfAccount::where('created_by', $company)->find($accountId) : null;
        $inventory = ChartOfAccount::where('created_by', $company)->where('account_code', '1200')->first();
        if (!$account || !$inventory || $account->id === $inventory->id) {
            throw ValidationException::withMessages(['journal_reason' => __('Choose the opening difference account (not 1200 Inventory) first.')]);
        }

        return DB::transaction(function () use ($company, $snapshotId, $reason, $today, $account, $inventory) {
            $snapshot = DB::table('stock_opening_snapshots')->where('created_by', $company)->where('id', $snapshotId)->lockForUpdate()->first() ?? abort(404);
            if ($snapshot->status !== 'approved') {
                throw ValidationException::withMessages(['journal_reason' => __('Approve the opening valuation first.')]);
            }
            if ($snapshot->journal_id) {
                throw ValidationException::withMessages(['journal_reason' => __('The opening difference is already posted.')]);
            }
            $tie = $this->tieOut($company);
            if (!$tie['complete']) {
                throw ValidationException::withMessages(['journal_reason' => __('Some units have an unknown cost. Give them a cost before posting a difference.')]);
            }
            $amount = abs((float) $tie['difference']);
            if ($amount < 0.01) {
                throw ValidationException::withMessages(['journal_reason' => __('The cost history already agrees with GL 1200.')]);
            }
            [$debit, $credit] = $tie['difference'] > 0 ? [$inventory->id, $account->id] : [$account->id, $inventory->id];
            $currency = company_setting('defaultCurrency', $company) ?: 'QAR';
            $description = mb_substr('Inventory opening valuation difference: '.$reason, 0, 500);
            $journal = JournalEntry::create([
                'journal_date' => $today, 'entry_type' => 'automatic', 'reference_type' => 'inventory_opening', 'reference_id' => $snapshot->id,
                'description' => $description, 'total_debit' => $amount, 'total_credit' => $amount,
                'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $amount, 'base_amount' => $amount,
                'status' => 'posted', 'creator_id' => Auth::id(), 'created_by' => $company,
            ]);
            foreach ([[$debit, $amount, 0], [$credit, 0, $amount]] as [$accountId, $dr, $cr]) {
                JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $accountId, 'description' => mb_substr($description, 0, 255),
                    'debit_amount' => $dr, 'credit_amount' => $cr, 'creator_id' => Auth::id(), 'created_by' => $company]);
            }
            app(JournalService::class)->updateAccountBalances($journal);
            DB::table('stock_opening_snapshots')->where('id', $snapshot->id)->update(['journal_id' => $journal->id, 'journal_reason' => mb_substr($reason, 0, 500), 'updated_at' => now()]);
            app(AuditTrail::class)->summary('inventory_opening', $company, $snapshot->id, 'Opening valuation '.$snapshot->id, 'difference posted',
                ['journal_id' => $journal->id, 'amount' => $tie['difference'], 'reason' => $reason]);

            return $journal;
        });
    }

    /** What must hold before costing can become authoritative (E1d). Every check must pass; Unknown units are a warning. */
    public function readiness(int $company): array
    {
        $checks = [];
        $add = function (string $key, string $label, bool $ok, ?string $detail = null, bool $warning = false) use (&$checks) {
            $checks[] = ['key' => $key, 'label' => $label, 'ok' => $ok, 'detail' => $detail, 'warning' => $warning];
        };
        $approved = DB::table('stock_opening_snapshots')->where('created_by', $company)->where('status', 'approved')->exists();
        $add('snapshot', __('Opening valuation approved'), $approved);
        $gaps = count(array_filter($this->gaps($company), fn ($g) => abs($g['quantity']) > 0.00001));
        $add('gaps', __('Every warehouse\'s stock is in the cost history'), $gaps === 0, $gaps ? __(':n warehouse line(s) differ', ['n' => $gaps]) : null);
        $negative = DB::table('stock_costing_products')->where('created_by', $company)->where(fn ($q) => $q->where('known_quantity', '<', 0)->orWhere('unknown_quantity', '<', 0))->count();
        $add('negative', __('No negative balance in the cost history'), $negative === 0, $negative ? __(':n product(s)', ['n' => $negative]) : null);
        $diag = fn (string $event) => DB::table('stock_valuation_layers')->where('created_by', $company)->where('event', $event)->whereNull('compensated_at');
        $unmatched = $diag('true_up_unmatched')->count();
        $add('unmatched', __('Every bill match has a costed receipt line'), $unmatched === 0, $unmatched ? __(':n match(es)', ['n' => $unmatched]) : null);
        $untraceable = $diag('credit_cogs')->whereNull('value')->count();
        $add('credit', __('Every credit note line has an original cost'), $untraceable === 0, $untraceable ? __(':n line(s)', ['n' => $untraceable]) : null);
        $covered = \Workdo\DoubleEntry\Services\FinanceReports\InventoryCostingReports::NOT_COVERED === ['Zoho migration (historical data, no costs)'];
        $add('writers', __('Every stock change records its cost (historical Zoho data excluded)'), $covered);
        $accounts = ChartOfAccount::where('created_by', $company)->whereIn('account_code', ['1200', '5100'])->count() === 2;
        $add('accounts', __('Inventory (1200) and cost of sales (5100) accounts exist'), $accounts);
        $tie = $this->tieOut($company);
        $add('gl', __('Cost history known value equals GL 1200'), $tie['difference'] !== null && abs($tie['difference']) < 0.01,
            $tie['difference'] === null ? __('No 1200 account') : __('Difference :amount', ['amount' => number_format((float) $tie['difference'], 2)]));
        $add('unknown', __('Units with an unknown cost (these products cannot be posted once costing is authoritative)'), $tie['unknown_units'] <= 0.00001,
            $tie['unknown_units'] > 0 ? (string) $tie['unknown_units'] : null, true);

        return ['ready' => collect($checks)->every(fn ($c) => $c['ok'] || $c['warning']), 'checks' => $checks];
    }

    /** Snapshot totals for display and audit. */
    public function totals(int $snapshotId): array
    {
        $lines = DB::table('stock_opening_snapshot_lines')->where('snapshot_id', $snapshotId)->get();

        return [
            'lines' => $lines->count(),
            'known_value' => round($lines->whereNotNull('cost')->sum(fn ($l) => round((float) $l->quantity * (float) $l->cost, 2)), 2),
            'unknown_units' => round((float) $lines->where('confirmed', true)->whereNull('cost')->sum('quantity'), 4),
            'unconfirmed' => $lines->where('confirmed', false)->count(),
        ];
    }

    /**
     * Per warehouse: stock on hand less the net quantity already in the cost history (company products only).
     * $lock locks the product costing rows first, so nothing moves while approval compares.
     *
     * @return array<int, array{product_id:int, warehouse_id:int, quantity:float}>
     */
    public function gaps(int $company, bool $lock = false): array
    {
        $products = DB::table('product_service_items')->where('created_by', $company)->where('type', 'product')->pluck('id');
        if ($lock) {
            foreach ($products as $productId) {
                DB::table('stock_costing_products')->insertOrIgnore(['created_by' => $company, 'product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('stock_costing_products')->where('created_by', $company)->whereIn('product_id', $products)->lockForUpdate()->get();
        }
        $history = DB::table('stock_valuation_layers')->where('created_by', $company)->whereNotNull('warehouse_id')->groupBy('product_id', 'warehouse_id')
            ->selectRaw('product_id, warehouse_id, SUM(quantity) as qty')->get()->mapWithKeys(fn ($r) => [$r->product_id.':'.$r->warehouse_id => (float) $r->qty]);
        $stock = DB::table('warehouse_stocks')->whereIn('product_id', $products)->get(['product_id', 'warehouse_id', 'quantity'])
            ->mapWithKeys(fn ($r) => [$r->product_id.':'.$r->warehouse_id => (float) $r->quantity]);
        $gaps = [];
        foreach ($stock->keys()->merge($history->keys())->unique() as $key) {
            $quantity = round(($stock[$key] ?? 0) - ($history[$key] ?? 0), 4);
            if (abs($quantity) > 0.00001) {
                [$product, $warehouse] = array_map('intval', explode(':', $key));
                $gaps[] = ['product_id' => $product, 'warehouse_id' => $warehouse, 'quantity' => $quantity];
            }
        }

        return $gaps;
    }

    /** Cost hint: last posted bill's posted inventory share per unit, else latest stock movement cost. Purchase price is never used. */
    private function hint(int $company, int $productId): array
    {
        $bill = DB::table('purchase_invoice_items as i')->join('purchase_invoices as b', 'b.id', '=', 'i.invoice_id')
            ->where('b.created_by', $company)->where('i.product_id', $productId)->where('i.quantity', '>', 0)->whereIn('b.status', ['posted', 'partial', 'paid', 'overdue'])
            ->orderByDesc('b.invoice_date')->orderByDesc('b.id')->first(['b.id as bill_id', 'b.invoice_number', 'i.id as item_id', 'i.quantity']);
        if ($bill) {
            $invoice = \App\Models\PurchaseInvoice::find($bill->bill_id);
            $values = $invoice ? app(JournalService::class)->purchaseLineValues($invoice) : [];
            if (isset($values[$bill->item_id])) {
                return ['cost' => round((float) $values[$bill->item_id] / (float) $bill->quantity, 6), 'basis' => mb_substr(__('Last bill :number (posted cost)', ['number' => $bill->invoice_number ?? $bill->bill_id]), 0, 120)];
            }
        }
        $movement = DB::table('stock_movements')->where('created_by', $company)->where('product_id', $productId)->where('unit_cost', '>', 0)->orderByDesc('id')->value('unit_cost');

        return $movement ? ['cost' => round((float) $movement, 6), 'basis' => __('Latest stock movement cost')] : ['cost' => null, 'basis' => null];
    }

    private function draft(int $company, int $snapshotId): object
    {
        $snapshot = DB::table('stock_opening_snapshots')->where('created_by', $company)->where('id', $snapshotId)->first() ?? abort(404);
        if ($snapshot->status !== 'draft') {
            throw ValidationException::withMessages(['snapshot' => __('Only a draft opening valuation can be changed.')]);
        }

        return $snapshot;
    }

    private function assertOn(int $company): void
    {
        if (!StockCosting::enabled($company)) {
            throw ValidationException::withMessages(['snapshot' => __('Inventory costing is switched off.')]);
        }
    }
}
