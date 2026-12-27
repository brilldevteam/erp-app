<?php

namespace Workdo\ProductService\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\Account\Services\JournalService;
use Workdo\Account\Services\PeriodLock;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\StockCount;
use Workdo\ProductService\Models\StockCountLine;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * Stock counts (Shakir Part C stage C4, PROVISIONAL policy, switched off unless stock_counts_enabled is on).
 *
 * draft (Yet to start) -> counting -> submitted (Pending approval) -> approved (Completed) -> reversed; draft, counting
 * or submitted -> cancelled; submitted -> counting for a recount (D4b). With a separate approver required, no user who
 * ever submitted the count can approve it.
 * Approval takes the stock on hand at that moment, sets the stock to the counted quantity, records one stock
 * movement per changed product and, when posting is on, one gain/loss journal. A difference whose cost is
 * unknown blocks approval: it is never valued as zero. Old manual adjustments are not touched.
 */
class StockCountService
{
    public function __construct(private PeriodLock $periods)
    {
    }

    /** A new draft count. Without product ids it lists every stock product held in the warehouse. */
    public function create(array $data, int $userId): StockCount
    {
        $companyId = creatorId();
        if (!empty($data['request_token']) && ($existing = StockCount::where('created_by', $companyId)->where('request_token', $data['request_token'])->first())) {
            return $existing;
        }
        $this->periods->assertOpen($companyId, $data['count_date']);

        $products = ProductServiceItem::where('created_by', $companyId)->where('type', 'product');
        if (!empty($data['product_ids'])) {
            $products->whereIn('id', $data['product_ids']);
        } else {
            $products->whereIn('id', WarehouseStock::where('warehouse_id', $data['warehouse_id'])->pluck('product_id'));
        }
        $productIds = $products->orderBy('name')->pluck('id')->all();
        if ($productIds === [] || (!empty($data['product_ids']) && count($productIds) !== count(array_unique($data['product_ids'])))) {
            throw ValidationException::withMessages(['product_ids' => __('Choose stock products of this company to count.')]);
        }

        return app(AuditTrail::class)->created(function () use ($data, $userId, $companyId, $productIds) {
            $count = StockCount::create([
                'count_number' => $this->nextNumber($companyId, $data['count_date']),
                'warehouse_id' => $data['warehouse_id'],
                'count_date' => $data['count_date'],
                'notes' => $data['notes'] ?? null,
                'request_token' => $data['request_token'] ?? null,
                'creator_id' => $userId,
                'created_by' => $companyId,
            ]);
            foreach ($productIds as $productId) {
                $count->lines()->create(['product_id' => $productId]);
            }

            return $count;
        });
    }

    /** Counted quantities, while the count is a draft. An empty value means not counted yet. */
    public function saveCounts(StockCount $count, array $quantities): StockCount
    {
        return app(AuditTrail::class)->record($count, 'changed', function () use ($count, $quantities) {
            $count = $this->locked($count, ['draft', 'counting']);
            $lines = $count->lines()->get()->keyBy('id');
            foreach ($quantities as $lineId => $quantity) {
                $line = $lines->get((int) $lineId) ?? throw ValidationException::withMessages(['counts' => __('The selected count line is not available.')]);
                if ($quantity !== null && $quantity !== '' && (!is_numeric($quantity) || (float) $quantity < 0)) {
                    throw ValidationException::withMessages(['counts' => __('Counted quantities must be 0 or more.')]);
                }
                $line->update(['counted_quantity' => $quantity === null || $quantity === '' ? null : round((float) $quantity, 4)]);
            }
            if ($count->status === 'draft' && $count->lines()->whereNotNull('counted_quantity')->exists()) {
                $count->update(['status' => 'counting']);
            }

            return $count;
        });
    }

    public function submit(StockCount $count, int $userId): StockCount
    {
        return app(AuditTrail::class)->record($count, 'submitted', function () use ($count, $userId) {
            $count = $this->locked($count, ['draft', 'counting']);
            if ($count->lines()->whereNull('counted_quantity')->exists()) {
                throw ValidationException::withMessages(['counts' => __('Enter a counted quantity for every product before submitting.')]);
            }
            $submitters = array_values(array_unique(array_merge(array_map('intval', (array) $count->submitters), [$userId])));
            $count->update(['status' => 'submitted', 'submitted_by' => $userId, 'submitted_at' => now(), 'submitters' => $submitters]);

            return $count;
        });
    }

    /** Back to draft, for a recount. */
    public function recount(StockCount $count): StockCount
    {
        return app(AuditTrail::class)->record($count, 'reverted_to_draft', function () use ($count) {
            $count = $this->locked($count, ['submitted']);
            $count->update(['status' => 'counting', 'submitted_by' => null, 'submitted_at' => null]);

            return $count;
        });
    }

    public function cancel(StockCount $count, int $userId, ?string $reason): StockCount
    {
        return app(AuditTrail::class)->record($count, 'cancelled', function () use ($count, $userId, $reason) {
            $count = $this->locked($count, ['draft', 'counting', 'submitted']);
            $count->update(['status' => 'cancelled', 'cancelled_by' => $userId, 'cancelled_at' => now(), 'cancel_reason' => $reason]);

            return $count;
        });
    }

    /**
     * What approving now would do: per line the stock on hand, difference, cost and value (null = unknown),
     * and the journal lines when posting is on. Nothing is saved.
     */
    public function preview(StockCount $count): array
    {
        $companyId = (int) $count->created_by;
        $method = StockCountPolicy::valuation($companyId);
        $stock = WarehouseStock::where('warehouse_id', $count->warehouse_id)->whereIn('product_id', $count->lines->pluck('product_id'))->pluck('quantity', 'product_id');
        $lines = [];
        foreach ($count->lines as $line) {
            $lines[] = $this->valueLine($line, (float) ($stock[$line->product_id] ?? 0), $method, $companyId);
        }

        return ['method' => $method, 'lines' => $lines, 'journal' => StockCountPolicy::posting($companyId) ? $this->journalLines($lines, $companyId, false) : []];
    }

    /** Sets the stock to the counted quantities. Stock, movements and journal are one transaction. */
    public function approve(StockCount $count, int $userId): StockCount
    {
        return app(AuditTrail::class)->record($count, 'approved', function () use ($count, $userId) {
            $count = $this->locked($count, ['submitted']);
            $companyId = (int) $count->created_by;
            $submitters = array_map('intval', array_filter(array_merge((array) $count->submitters, [$count->submitted_by])));
            if (StockCountPolicy::separateApprover($companyId) && in_array($userId, $submitters, true)) {
                throw ValidationException::withMessages(['approve' => __('You submitted this count, so another user must approve it.')]);
            }
            $this->periods->assertOpen($companyId, $count->count_date);
            app(\Workdo\Account\Services\ModuleLock::class)->assertOpen($companyId, ['inventory'], $count->count_date);
            $method = StockCountPolicy::valuation($companyId);
            $posting = StockCountPolicy::posting($companyId);
            $accounts = $posting ? StockCountPolicy::accounts($companyId) : null;

            $rows = [];
            foreach ($count->lines()->orderBy('id')->get() as $line) {
                $stock = WarehouseStock::where('warehouse_id', $count->warehouse_id)->where('product_id', $line->product_id)->lockForUpdate()->first();
                $rows[] = $this->valueLine($line, (float) ($stock->quantity ?? 0), $method, $companyId) + ['line' => $line, 'stock' => $stock];
            }
            $unknown = array_filter($rows, fn ($row) => $row['difference'] != 0 && $row['unit_cost'] === null);
            if ($unknown !== []) {
                throw ValidationException::withMessages(['counts' => __('The cost of :items is unknown, so the difference cannot be valued. Set a cost, or choose another valuation method, then approve.', [
                    'items' => implode(', ', array_map(fn ($row) => $row['item'], $unknown)),
                ])]);
            }

            foreach ($rows as $row) {
                $movementId = null;
                if ($row['difference'] != 0) {
                    $this->setStock($row['stock'], (int) $count->warehouse_id, (int) $row['line']->product_id, (float) $row['line']->counted_quantity);
                    $movementId = $this->movement($count, (int) $row['line']->product_id, $row['difference'], (float) $row['unit_cost'],
                        'Stock count correction', $count->count_date->toDateString(), $userId)->id;
                    // Finance phase 2 E1a (PROVISIONAL, shadow): a gain comes in at the count's cost, a loss leaves at the average.
                    $costing = app(StockCosting::class);
                    $line = 'line:'.$row['line']->id;
                    $row['difference'] > 0
                        ? $costing->in($companyId, (int) $row['line']->product_id, (int) $count->warehouse_id, (float) $row['difference'], $row['unit_cost'] === null ? null : (float) $row['unit_cost'],
                            'stock_count', (int) $count->id, $line, $count->count_date->toDateString())
                        : $costing->out($companyId, (int) $row['line']->product_id, (int) $count->warehouse_id, -(float) $row['difference'], 'stock_count', (int) $count->id, $line, $count->count_date->toDateString());
                }
                $row['line']->update(['system_quantity' => $row['system'], 'difference' => $row['difference'], 'unit_cost' => $row['unit_cost'],
                    'value' => $row['value'], 'stock_movement_id' => $movementId]);
            }

            $journalId = $posting ? $this->postJournal($count, $this->journalLines($rows, $companyId, true, $accounts), $userId) : null;
            $count->update(['status' => 'approved', 'approved_by' => $userId, 'approved_at' => now(), 'valuation_method' => $method,
                'posting_mode' => $journalId ? 'posted' : 'quantity', 'journal_entry_id' => $journalId]);

            return $count;
        });
    }

    /**
     * Takes the approved differences back out of stock and posts a compensating journal. Both are dated on the count
     * date while its month is open, otherwise both today (D4b): stock and GL history never diverge.
     */
    public function reverse(StockCount $count, int $userId, string $reason): StockCount
    {
        return app(AuditTrail::class)->record($count, 'reversed', function () use ($count, $userId, $reason) {
            $count = $this->locked($count, ['approved']);
            $countDate = $count->count_date->toDateString();
            $today = $this->periods->isClosed((int) $count->created_by, $countDate) ? now()->toDateString() : $countDate;
            $this->periods->assertOpen((int) $count->created_by, $today, true);
            app(\Workdo\Account\Services\ModuleLock::class)->assertOpen((int) $count->created_by, ['inventory'], $today, true);
            app(StockCosting::class)->reverseSource((int) $count->created_by, 'stock_count', (int) $count->id, $today, 'Stock count reversed');
            foreach ($count->lines()->where('difference', '!=', 0)->orderBy('id')->get() as $line) {
                $stock = WarehouseStock::where('warehouse_id', $count->warehouse_id)->where('product_id', $line->product_id)->lockForUpdate()->first();
                $current = (float) ($stock->quantity ?? 0);
                $new = round($current - (float) $line->difference, 4);
                if ($new < -0.00001) {
                    throw ValidationException::withMessages(['reverse' => __('Only :have of :item is in stock now, so the count cannot be reversed.', [
                        'have' => $this->qty($current), 'item' => (string) optional($line->product)->name,
                    ])]);
                }
                $this->setStock($stock, (int) $count->warehouse_id, (int) $line->product_id, $new);
                $movement = $this->movement($count, (int) $line->product_id, -(float) $line->difference, (float) $line->unit_cost, 'Stock count reversal', $today, $userId);
                $line->update(['reversal_movement_id' => $movement->id]);
            }

            $reversalId = null;
            if ($count->journal_entry_id) {
                $journal = JournalEntry::where('created_by', $count->created_by)->findOrFail($count->journal_entry_id);
                $lines = JournalEntryItem::where('journal_entry_id', $journal->id)->orderBy('id')->get();
                $total = round((float) $lines->sum('debit_amount'), 2);
                $currency = company_setting('defaultCurrency', $count->created_by) ?: 'QAR';
                $reversal = JournalEntry::create([
                    'journal_date' => $today, 'entry_type' => 'automatic', 'reference_type' => 'stock_count_reversal', 'reference_id' => $count->id,
                    'description' => mb_substr("Reversal of {$journal->journal_number} for {$count->count_number}: {$reason}", 0, 500), 'total_debit' => $total, 'total_credit' => $total,
                    'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $total, 'base_amount' => $total,
                    'status' => 'posted', 'creator_id' => $userId, 'created_by' => $count->created_by,
                ]);
                foreach ($lines as $line) {
                    JournalEntryItem::create(['journal_entry_id' => $reversal->id, 'account_id' => $line->account_id, 'description' => mb_substr('Reversal: '.$line->description, 0, 255),
                        'debit_amount' => $line->credit_amount, 'credit_amount' => $line->debit_amount, 'creator_id' => $userId, 'created_by' => $count->created_by]);
                }
                app(JournalService::class)->updateAccountBalances($reversal);
                $reversalId = $reversal->id;
            }
            $count->update(['status' => 'reversed', 'reversed_by' => $userId, 'reversed_at' => now(), 'reverse_reason' => $reason, 'reversal_journal_id' => $reversalId]);

            return $count;
        });
    }

    /** The cost of one unit, in the company currency, or null when it is unknown. */
    public function unitCost(int $productId, string $method, int $companyId): ?float
    {
        // Finance phase 2 E1d (PROVISIONAL): with the cost history authoritative, a count is valued at the company
        // moving average whatever the chosen method; no known cost stays Unknown (null), never 0.
        if (StockCosting::authoritative($companyId)) {
            return app(StockCosting::class)->averageCost($companyId, $productId);
        }
        if ($method === 'last_bill_price') {
            $row = DB::table('purchase_invoice_items as i')->join('purchase_invoices as b', 'b.id', '=', 'i.invoice_id')
                ->where('b.created_by', $companyId)->where('i.product_id', $productId)->whereIn('b.status', ['posted', 'partial', 'paid', 'overdue'])
                ->orderByDesc('b.invoice_date')->orderByDesc('b.id')->first(['i.unit_price', 'b.exchange_rate']);
            $cost = $row ? (float) $row->unit_price * ((float) $row->exchange_rate ?: 1) : 0.0;
        } else {
            $cost = (float) ProductServiceItem::whereKey($productId)->value('purchase_price');
        }

        return $cost > 0 ? round($cost, 6) : null;
    }

    private function valueLine(StockCountLine $line, float $system, string $method, int $companyId): array
    {
        $counted = $line->counted_quantity === null ? null : (float) $line->counted_quantity;
        $difference = $counted === null ? 0.0 : round($counted - $system, 4);
        $cost = $this->unitCost((int) $line->product_id, $method, $companyId);

        return [
            'line_id' => $line->id,
            'item' => (string) optional($line->product)->name,
            'system' => round($system, 4),
            'counted' => $counted,
            'difference' => $difference,
            'unit_cost' => $cost,
            'value' => $cost === null ? null : round($difference * $cost, 2),
        ];
    }

    /** Dr loss / Cr inventory for shortages, Dr inventory / Cr gain for surpluses. */
    private function journalLines(array $rows, int $companyId, bool $strict, ?array $accounts = null): array
    {
        if (!$accounts) {
            try {
                $accounts = StockCountPolicy::accounts($companyId);
            } catch (ValidationException $e) {
                if ($strict) {
                    throw $e;
                }

                return [];
            }
        }
        $loss = round(array_sum(array_map(fn ($row) => $row['value'] !== null && $row['value'] < 0 ? -$row['value'] : 0, $rows)), 2);
        $gain = round(array_sum(array_map(fn ($row) => $row['value'] !== null && $row['value'] > 0 ? $row['value'] : 0, $rows)), 2);
        $lines = [];
        if ($loss > 0) {
            $lines[] = ['account_id' => $accounts['loss'], 'debit' => $loss, 'credit' => 0, 'description' => 'Stock count loss'];
            $lines[] = ['account_id' => $accounts['inventory'], 'debit' => 0, 'credit' => $loss, 'description' => 'Stock count loss'];
        }
        if ($gain > 0) {
            $lines[] = ['account_id' => $accounts['inventory'], 'debit' => $gain, 'credit' => 0, 'description' => 'Stock count gain'];
            $lines[] = ['account_id' => $accounts['gain'], 'debit' => 0, 'credit' => $gain, 'description' => 'Stock count gain'];
        }

        return $lines;
    }

    private function postJournal(StockCount $count, array $lines, int $userId): ?int
    {
        if ($lines === []) {
            return null;
        }
        $total = round(array_sum(array_column($lines, 'debit')), 2);
        $currency = company_setting('defaultCurrency', $count->created_by) ?: 'QAR';
        $journal = JournalEntry::create([
            'journal_date' => $count->count_date, 'entry_type' => 'automatic', 'reference_type' => 'stock_count', 'reference_id' => $count->id,
            'description' => 'Stock count '.$count->count_number, 'total_debit' => $total, 'total_credit' => $total,
            'currency_code' => $currency, 'base_currency_code' => $currency, 'exchange_rate' => 1, 'foreign_amount' => $total, 'base_amount' => $total,
            'status' => 'posted', 'creator_id' => $userId, 'created_by' => $count->created_by,
        ]);
        foreach ($lines as $row) {
            JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $row['account_id'], 'description' => $row['description'].' '.$count->count_number,
                'debit_amount' => $row['debit'], 'credit_amount' => $row['credit'], 'creator_id' => $userId, 'created_by' => $count->created_by]);
        }
        app(JournalService::class)->updateAccountBalances($journal);

        return $journal->id;
    }

    private function setStock(?WarehouseStock $stock, int $warehouseId, int $productId, float $quantity): void
    {
        if ($stock) {
            $stock->update(['quantity' => round($quantity, 4)]);
        } else {
            WarehouseStock::create(['warehouse_id' => $warehouseId, 'product_id' => $productId, 'quantity' => round($quantity, 4)]);
        }
    }

    private function movement(StockCount $count, int $productId, float $quantity, float $unitCost, string $reason, string $date, int $userId): StockMovement
    {
        return StockMovement::create([
            'product_id' => $productId, 'warehouse_id' => $count->warehouse_id, 'quantity' => round($quantity, 4), 'unit_cost' => $unitCost,
            'total_cost' => round(abs($quantity) * $unitCost, 4), 'movement_type' => 'adjustment', 'reason' => $reason, 'notes' => $count->count_number,
            'reference_type' => 'stock_count', 'reference_id' => $count->id, 'movement_date' => $date,
            'creator_id' => $userId ?: Auth::id(), 'created_by' => $count->created_by,
        ]);
    }

    /** The count, locked, in one of the allowed statuses. */
    private function locked(StockCount $count, array $statuses): StockCount
    {
        $count = StockCount::whereKey($count->id)->lockForUpdate()->firstOrFail();
        if (!in_array($count->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => __('This stock count is :status, so this cannot be done.', ['status' => __(ucfirst($count->status))])]);
        }

        return $count;
    }

    private function nextNumber(int $companyId, string $date): string
    {
        $prefix = 'SC-'.substr($date, 0, 7).'-';
        $last = StockCount::where('created_by', $companyId)->where('count_number', 'like', $prefix.'%')->lockForUpdate()->orderByDesc('count_number')->value('count_number');

        return $prefix.str_pad((string) ($last ? ((int) substr($last, strlen($prefix)) + 1) : 1), 3, '0', STR_PAD_LEFT);
    }

    private function qty(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.') ?: '0';
    }
}
