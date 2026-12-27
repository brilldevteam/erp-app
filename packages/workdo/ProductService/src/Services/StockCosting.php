<?php

namespace Workdo\ProductService\Services;

use App\Support\ProvisionalFeatures;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 E1a (PROVISIONAL, shadow mode): records every stock change with its cost in `stock_valuation_layers`
 * and keeps a company-level moving average per product in `stock_costing_products`. Nothing reads it for reports or
 * journals yet; the diagnostics report compares it with stock and GL. Off for a company (no rows written) unless
 * `inventory_costing_enabled` is "on".
 *
 * Rules (plan section 11.1): inflows with a known cost add to the average, inflows without one are Unknown and never
 * take a later cost; outflows take known units at the average first, then unknown units; every outflow stores its own
 * cost, and a reversal mirrors that stored cost instead of recomputing the average; the product's costing row is
 * locked before the average is read, so a product with no history is protected too; a source line and event is
 * written once per generation, and a repost after a reversal is the next generation. E1b adds attribution (which
 * inflow layers an outflow used), the bill price true-up and diagnostic entries (plan section 12.5).
 */
class StockCosting
{
    public const ENABLED = 'inventory_costing_enabled';
    public const PERMISSION = 'manage-inventory-costing';
    /** Company setting (E1b): the warehouse repair and maintenance parts come from while costing is on. */
    public const PARTS_WAREHOUSE = 'inventory_costing_parts_warehouse';
    /** Diagnostic entries (E1b): recorded for later stages, never change known quantity or value. */
    public const DIAGNOSTIC = ['true_up_sold', 'true_up_unmatched', 'credit_cogs'];
    /**
     * Company setting (E1d): "on" makes the cost history authoritative: cost of sales, the price true-up on sold units,
     * stock count values and the inventory reports read it. Needs ENABLED and the opening readiness check (plan 13.5).
     */
    public const AUTHORITATIVE = 'inventory_costing_authoritative';
    /** When AUTHORITATIVE was last switched on; only outflows after it get a posted true-up. */
    public const AUTHORITATIVE_AT = 'inventory_costing_authoritative_at';

    public static function enabled(int $company): bool
    {
        return ProvisionalFeatures::on(self::ENABLED, $company) && Schema::hasTable('stock_valuation_layers');
    }

    /** E1d: the cost history drives cost of sales and reports. Off unless both switches are on and the server lock allows it. */
    public static function authoritative(int $company): bool
    {
        return self::enabled($company) && ProvisionalFeatures::on(self::AUTHORITATIVE, $company);
    }

    /**
     * The stored cost of a source's active layers whose line starts with one of $prefixes (E1d). Returns the absolute
     * value, the units without a known cost and the number of layers, so a caller can refuse Unknown instead of using 0.
     *
     * @return array{value: float, unknown: float, quantity: float, layers: int}
     */
    public function sourceCost(int $company, string $sourceType, int $sourceId, array $prefixes, string $event): array
    {
        $layers = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->where('event', $event)->whereNull('compensated_at')
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $q->orWhere('source_line', 'like', $prefix.'%');
                }
            })->get();

        return ['value' => round(abs((float) $layers->sum('value')), 2), 'unknown' => round(abs((float) $layers->sum('unknown_quantity')), 4),
            'quantity' => round(abs((float) $layers->sum('quantity')), 4), 'layers' => $layers->count()];
    }

    /** The company moving average of a product, or null when no unit has a known cost (E1d). */
    public function averageCost(int $company, int $productId): ?float
    {
        $row = DB::table('stock_costing_products')->where('created_by', $company)->where('product_id', $productId)->first();

        return $row && (float) $row->known_quantity > 0 ? round((float) $row->known_value / (float) $row->known_quantity, 6) : null;
    }

    /** True for a stocked product of the company (only these have cost history). */
    public function stocked(int $company, int $productId): bool
    {
        return DB::table('product_service_items')->where('id', $productId)->where('created_by', $company)->where('type', 'product')->exists();
    }

    /** An inflow. $unitCost null = unknown cost. Returns the layer id, or null when costing is off or the item is not stocked. */
    public function in(int $company, int $productId, ?int $warehouseId, float $quantity, ?float $unitCost, string $sourceType, int $sourceId, ?string $line, string $date, string $event = 'in', ?string $note = null): ?int
    {
        if ($quantity <= 0 || !$this->tracked($company, $productId)) {
            return null;
        }

        return DB::transaction(function () use ($company, $productId, $warehouseId, $quantity, $unitCost, $sourceType, $sourceId, $line, $date, $event, $note) {
            $row = $this->lockProduct($company, $productId);
            if ($existing = $this->active($company, $sourceType, $sourceId, $line, $event)) {
                return $existing;
            }
            $known = $unitCost !== null;
            $value = $known ? round($quantity * $unitCost, 2) : null;
            $id = $this->write($company, $productId, $warehouseId, $date, $event, $sourceType, $sourceId, $line, $quantity, $known ? 0.0 : $quantity, $known ? $unitCost : null, $value, $note);
            $this->apply($row, $known ? $quantity : 0.0, (float) ($value ?? 0), $known ? 0.0 : $quantity);

            return $id;
        });
    }

    /**
     * An outflow at the current average (or at $unitCost when the source fixes it, as a purchase return at its bill
     * cost). Known units go first, then unknown ones; more than is on hand leaves the rest unknown and flagged.
     */
    public function out(int $company, int $productId, ?int $warehouseId, float $quantity, string $sourceType, int $sourceId, ?string $line, string $date, ?float $unitCost = null, string $event = 'out', ?string $note = null): ?int
    {
        if ($quantity <= 0 || !$this->tracked($company, $productId)) {
            return null;
        }

        return DB::transaction(function () use ($company, $productId, $warehouseId, $quantity, $sourceType, $sourceId, $line, $date, $unitCost, $event, $note) {
            $row = $this->lockProduct($company, $productId);
            if ($existing = $this->active($company, $sourceType, $sourceId, $line, $event)) {
                return $existing;
            }
            $knownQty = (float) $row->known_quantity;
            $fromKnown = round(min($quantity, max($knownQty, 0)), 4);
            $fromUnknown = round($quantity - $fromKnown, 4);
            if ($unitCost === null && $fromKnown > 0) {
                $unitCost = round((float) $row->known_value / $knownQty, 6);
            }
            // Taking all known units takes all their value, so rounding never leaves a remainder on an empty product.
            $value = $fromKnown > 0 ? ($fromKnown >= $knownQty - 0.00001 && $knownQty > 0 && $unitCost === round((float) $row->known_value / $knownQty, 6)
                ? round((float) $row->known_value, 2) : round($fromKnown * (float) $unitCost, 2)) : null;
            $onHandUnknown = max((float) $row->unknown_quantity, 0);
            if ($fromUnknown > $onHandUnknown + 0.00001) {
                $note = trim(($note ? $note.' ' : '').'More than on hand: '.round($fromUnknown - $onHandUnknown, 4).' unit(s) without history.');
            }
            $id = $this->write($company, $productId, $warehouseId, $date, $event, $sourceType, $sourceId, $line, -$quantity, -$fromUnknown,
                $fromKnown > 0 ? $unitCost : null, $value === null ? null : -$value, $note);
            $this->apply($row, -$fromKnown, -(float) ($value ?? 0), -$fromUnknown);
            if ($event === 'out' && $fromKnown > 0) {
                $this->attribute($company, $productId, $id, $fromKnown);
            }

            return $id;
        });
    }

    /** A transfer: quantity and value move between warehouses; the company average does not change. */
    public function transfer(int $company, int $productId, int $from, int $to, float $quantity, int $transferId, string $date): void
    {
        if ($quantity <= 0 || !$this->tracked($company, $productId)) {
            return;
        }
        DB::transaction(function () use ($company, $productId, $from, $to, $quantity, $transferId, $date) {
            $outId = $this->out($company, $productId, $from, $quantity, 'transfer', $transferId, null, $date, null, 'transfer_out');
            $out = DB::table('stock_valuation_layers')->find($outId);
            $unknown = abs((float) $out->unknown_quantity);
            $known = round($quantity - $unknown, 4);
            $row = $this->lockProduct($company, $productId);
            if (!$this->active($company, 'transfer', $transferId, null, 'transfer_in')) {
                $this->write($company, $productId, $to, $date, 'transfer_in', 'transfer', $transferId, null, $quantity, $unknown,
                    $out->unit_cost === null ? null : (float) $out->unit_cost, $out->value === null ? null : -(float) $out->value, null);
                $this->apply($row, $known, -(float) ($out->value ?? 0), $unknown);
            }
        });
    }

    /**
     * Reverses every active layer of a source with its own stored quantity and cost (a sales revert puts the units back
     * at the cost they left with). Returns how many layers were reversed. $only limits it to one event.
     */
    public function reverseSource(int $company, string $sourceType, int $sourceId, string $date, ?string $note = null, ?string $only = null): int
    {
        if (!Schema::hasTable('stock_valuation_layers')) {
            return 0;
        }

        return DB::transaction(function () use ($company, $sourceType, $sourceId, $date, $note, $only) {
            $layers = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', $sourceType)->where('source_id', $sourceId)
                ->whereNull('compensates_id')->whereNull('compensated_at')->when($only, fn ($q) => $q->where('event', $only))->orderBy('id')->get();
            foreach ($layers as $layer) {
                $row = $this->lockProduct($company, (int) $layer->product_id);
                $fresh = DB::table('stock_valuation_layers')->where('id', $layer->id)->lockForUpdate()->first();
                if ($fresh->compensated_at !== null) {
                    continue;
                }
                $quantity = -(float) $layer->quantity;
                $unknown = -(float) $layer->unknown_quantity;
                $value = $layer->value === null ? null : -(float) $layer->value;
                $id = $this->write($company, (int) $layer->product_id, $layer->warehouse_id ? (int) $layer->warehouse_id : null, $date, 'compensation', $sourceType, $sourceId,
                    $layer->source_line, $quantity, $unknown, $layer->unit_cost === null ? null : (float) $layer->unit_cost, $value, $note, $layer->source_key);
                DB::table('stock_valuation_layers')->where('id', $id)->update(['compensates_id' => $layer->id]);
                DB::table('stock_valuation_layers')->where('id', $layer->id)->update(['compensated_at' => now()]);
                if (in_array($layer->event, self::DIAGNOSTIC, true)) {
                    continue;
                }
                $this->apply($row, round($quantity - $unknown, 4), (float) ($value ?? 0), $unknown);
                if ($layer->event === 'out' && Schema::hasTable('stock_layer_consumptions')) {
                    // The units come back, so the inflow layers they were taken from hold them again.
                    DB::table('stock_layer_consumptions')->where('created_by', $company)->where('out_layer_id', $layer->id)->whereNull('reversed_at')
                        ->update(['reversed_at' => now(), 'updated_at' => now()]);
                }
            }

            return $layers->count();
        });
    }

    /**
     * Bill price true-up (E1b, plan section 12.5). Each active receipt match of the bill re-costs its matched units to
     * the bill's posted inventory share. The receipt's units go to bills in match order; the units of this bill's slice
     * already used by outflows are "sold" (a diagnostic, no value change), the rest are "held" (a value-only layer that
     * moves the average). A match with no receipt item or no costed receipt layer is flagged instead.
     *
     * @param array<int, float> $values bill item id => posted inventory debit of that item (JournalService::purchaseLineValues)
     */
    public function trueUp(int $company, object $bill, array $values): void
    {
        if (!self::enabled($company) || !Schema::hasTable('goods_receipt_bill_matches')) {
            return;
        }
        $date = (string) ($bill->invoice_date ?? now()->toDateString());
        $items = DB::table('purchase_invoice_items')->where('invoice_id', $bill->id)->get()->keyBy('id');
        $matches = DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->orderBy('id')->get();
        // E1d: with the cost history authoritative, the sold share is posted (Dr/Cr cost of sales against Inventory), but
        // only for units that left after it was switched on; earlier sales were costed another way and stay diagnostic.
        $authoritative = self::authoritative($company);
        $activatedAt = $authoritative ? (string) (company_setting(self::AUTHORITATIVE_AT, $company) ?: '') : '';
        $postable = 0.0;
        foreach ($matches as $match) {
            $item = $items[$match->purchase_invoice_item_id] ?? null;
            if (!$item || !$item->product_id || !$this->tracked($company, (int) $item->product_id) || (float) $item->quantity <= 0) {
                continue;
            }
            $productId = (int) $item->product_id;
            $line = 'match:'.$match->id;
            $receipt = $match->goods_receipt_item_id ? DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', 'goods_receipt')
                ->where('source_line', 'item:'.$match->goods_receipt_item_id)->where('event', 'in')->whereNull('compensated_at')->first() : null;
            if (!$receipt || $receipt->unit_cost === null || !isset($values[$item->id])) {
                $this->diagnostic($company, $productId, null, 'true_up_unmatched', 'purchase_invoice', (int) $bill->id, $line, $date, null, null,
                    !$match->goods_receipt_item_id ? 'Match has no receipt line (made before receipt lines were linked).' : 'Receipt line has no costed history.');
                continue;
            }
            $difference = round((float) $values[$item->id] / (float) $item->quantity - (float) $receipt->unit_cost, 6);
            $matched = (float) $match->quantity;
            if (abs($difference * $matched) < 0.005) {
                continue;
            }
            $before = (float) DB::table('goods_receipt_bill_matches')->where('goods_receipt_item_id', $match->goods_receipt_item_id)
                ->where('status', 'active')->where('id', '<', $match->id)->sum('quantity');
            $sold = round(min(max($this->consumed((int) $receipt->id) - $before, 0), $matched), 4);
            $held = round($matched - $sold, 4);
            if ($authoritative && $sold > 0 && $activatedAt !== '') {
                $postable += round(min($sold, $this->consumedAfter((int) $receipt->id, $activatedAt)) * $difference, 2);
            }
            DB::transaction(function () use ($company, $productId, $receipt, $bill, $line, $date, $difference, $held, $sold) {
                $row = $this->lockProduct($company, $productId);
                if ($held > 0 && !$this->active($company, 'purchase_invoice', (int) $bill->id, $line, 'true_up')) {
                    $value = round($held * $difference, 2);
                    $this->write($company, $productId, $receipt->warehouse_id ? (int) $receipt->warehouse_id : null, $date, 'true_up', 'purchase_invoice', (int) $bill->id,
                        $line, 0, 0, $difference, $value, 'Bill price for '.$held.' held unit(s) of receipt layer '.$receipt->id.'.');
                    $this->apply($row, 0, $value, 0);
                }
                if ($sold > 0) {
                    $this->diagnostic($company, $productId, $receipt->warehouse_id ? (int) $receipt->warehouse_id : null, 'true_up_sold', 'purchase_invoice', (int) $bill->id,
                        $line, $date, $difference, round($sold * $difference, 2), 'Bill price for '.$sold.' unit(s) of receipt layer '.$receipt->id.' already sold (not posted).');
                }
            });
        }
        if (abs($postable) >= 0.01 && class_exists(\Workdo\Account\Services\JournalService::class)) {
            app(\Workdo\Account\Services\JournalService::class)->createPurchaseTrueUpJournal($bill, round($postable, 2));
        }
    }

    /** A diagnostic entry (no quantity, no change to known value). Written once per source line and event. */
    public function diagnostic(int $company, int $productId, ?int $warehouseId, string $event, string $sourceType, int $sourceId, ?string $line, string $date,
        ?float $unitCost, ?float $value, ?string $note): ?int
    {
        if (!in_array($event, self::DIAGNOSTIC, true) || !$this->tracked($company, $productId)) {
            return null;
        }
        if ($existing = $this->active($company, $sourceType, $sourceId, $line, $event)) {
            return $existing;
        }

        return $this->write($company, $productId, $warehouseId, $date, $event, $sourceType, $sourceId, $line, 0, 0, $unitCost, $value, $note);
    }

    /**
     * The stock row repair and maintenance parts are taken from. Off: exactly today's rule (the first row holding enough,
     * else the first row when $fallback). On: the company's parts warehouse, else the only warehouse holding the
     * product; anything else is refused so the cost history knows where the parts left from.
     */
    public function partsStock(int $company, int $productId, float $quantity, bool $fallback = false): ?\Workdo\ProductService\Models\WarehouseStock
    {
        $rows = \Workdo\ProductService\Models\WarehouseStock::where('product_id', $productId);
        if (!$this->tracked($company, $productId)) {
            $stock = (clone $rows)->where('quantity', '>=', $quantity)->first();

            return $stock ?: ($fallback ? (clone $rows)->first() : null);
        }
        $warehouse = (int) (company_setting(self::PARTS_WAREHOUSE, $company) ?: 0);
        if ($warehouse) {
            $stock = (clone $rows)->where('warehouse_id', $warehouse)->first();
        } else {
            $holding = (clone $rows)->where('quantity', '>', 0)->get();
            if ($holding->count() > 1) {
                throw new \RuntimeException(__('Choose the parts warehouse on the Stock Counts page: this part is held in more than one warehouse.'));
            }
            $stock = $holding->first();
        }

        return $stock && ($fallback || (float) $stock->quantity + 0.00001 >= $quantity) ? $stock : null;
    }

    /** The unit cost an active outflow of a source line left with, or null when it is unknown or not recorded. */
    public function outCost(int $company, string $sourceType, int $sourceId, string $line): ?float
    {
        if (!Schema::hasTable('stock_valuation_layers')) {
            return null;
        }
        $layers = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->where('source_line', 'like', $line.'%')->where('event', 'out')->whereNull('compensated_at')->get();
        $knownQty = $layers->sum(fn ($l) => abs((float) $l->quantity) - abs((float) $l->unknown_quantity));

        return $knownQty > 0 ? round(abs((float) $layers->sum('value')) / $knownQty, 6) : null;
    }

    /** The unit cost an active inflow of a source line came in at, or null. */
    public function inCost(int $company, string $sourceType, int $sourceId, string $line): ?float
    {
        if (!Schema::hasTable('stock_valuation_layers')) {
            return null;
        }
        $layer = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->where('source_line', $line)->where('event', 'in')->whereNull('compensated_at')->first();

        return $layer && $layer->unit_cost !== null ? (float) $layer->unit_cost : null;
    }

    /** Records which known inflow layers an outflow used, oldest first (attribution only). */
    private function attribute(int $company, int $productId, int $outLayerId, float $quantity): void
    {
        if (!Schema::hasTable('stock_layer_consumptions')) {
            return;
        }
        $layers = DB::table('stock_valuation_layers')->where('created_by', $company)->where('product_id', $productId)->where('event', 'in')
            ->whereNull('compensated_at')->whereNotNull('unit_cost')->orderBy('layer_date')->orderBy('id')->get();
        $left = $quantity;
        foreach ($layers as $layer) {
            if ($left <= 0.00001) {
                break;
            }
            $remaining = round((float) $layer->quantity - (float) $layer->unknown_quantity - $this->consumed((int) $layer->id), 4);
            if ($remaining <= 0) {
                continue;
            }
            $take = round(min($remaining, $left), 4);
            DB::table('stock_layer_consumptions')->insert(['created_by' => $company, 'out_layer_id' => $outLayerId, 'in_layer_id' => $layer->id,
                'quantity' => $take, 'created_at' => now(), 'updated_at' => now()]);
            $left = round($left - $take, 4);
        }
    }

    /** Units of an inflow layer used by active outflows created at or after $since (E1d). */
    private function consumedAfter(int $inLayerId, string $since): float
    {
        return (float) DB::table('stock_layer_consumptions as c')->join('stock_valuation_layers as o', 'o.id', '=', 'c.out_layer_id')
            ->where('c.in_layer_id', $inLayerId)->whereNull('c.reversed_at')->where('o.created_at', '>=', $since)->sum('c.quantity');
    }

    /** Units of an inflow layer used by active outflows. */
    private function consumed(int $inLayerId): float
    {
        return Schema::hasTable('stock_layer_consumptions')
            ? (float) DB::table('stock_layer_consumptions')->where('in_layer_id', $inLayerId)->whereNull('reversed_at')->sum('quantity')
            : 0.0;
    }

    /** Only stocked products are costed. */
    private function tracked(int $company, int $productId): bool
    {
        return self::enabled($company)
            && DB::table('product_service_items')->where('id', $productId)->where('created_by', $company)->where('type', 'product')->exists();
    }

    /** The product's costing row, created on first use, locked for this transaction. */
    private function lockProduct(int $company, int $productId): object
    {
        DB::table('stock_costing_products')->insertOrIgnore(['created_by' => $company, 'product_id' => $productId, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('stock_costing_products')->where('created_by', $company)->where('product_id', $productId)->lockForUpdate()->first();
    }

    /** The id of the active (not reversed) layer of a source line and event, if any. */
    private function active(int $company, string $sourceType, int $sourceId, ?string $line, string $event): ?int
    {
        $id = DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->where('event', $event)->whereNull('compensated_at')
            ->where(fn ($q) => $line === null ? $q->whereNull('source_line') : $q->where('source_line', $line))->value('id');

        return $id ? (int) $id : null;
    }

    private function write(int $company, int $productId, ?int $warehouseId, string $date, string $event, string $sourceType, int $sourceId, ?string $line,
        float $quantity, float $unknown, ?float $unitCost, ?float $value, ?string $note, ?string $compensating = null): int
    {
        $base = $compensating ? $compensating.':rev' : $sourceType.':'.$sourceId.':'.($line ?? '-').':'.$event;
        $generation = 1 + DB::table('stock_valuation_layers')->where('created_by', $company)->where('source_key', 'like', $base.':g%')
            ->where('source_key', 'not like', $base.':g%:%')->count();

        return (int) DB::table('stock_valuation_layers')->insertGetId([
            'created_by' => $company, 'product_id' => $productId, 'warehouse_id' => $warehouseId, 'layer_date' => substr($date, 0, 10),
            'event' => $event, 'source_type' => $sourceType, 'source_id' => $sourceId, 'source_line' => $line, 'source_key' => $base.':g'.$generation,
            'quantity' => round($quantity, 4), 'unknown_quantity' => round($unknown, 4), 'unit_cost' => $unitCost === null ? null : round($unitCost, 6),
            'value' => $value === null ? null : round($value, 2), 'note' => $note === null ? null : mb_substr($note, 0, 255),
            'creator_id' => Auth::id(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function apply(object $row, float $knownQty, float $knownValue, float $unknownQty): void
    {
        DB::table('stock_costing_products')->where('id', $row->id)->update([
            'known_quantity' => round((float) $row->known_quantity + $knownQty, 4),
            'known_value' => round((float) $row->known_value + $knownValue, 2),
            'unknown_quantity' => round((float) $row->unknown_quantity + $unknownQty, 4),
            'updated_at' => now(),
        ]);
        $row->known_quantity = round((float) $row->known_quantity + $knownQty, 4);
        $row->known_value = round((float) $row->known_value + $knownValue, 2);
        $row->unknown_quantity = round((float) $row->unknown_quantity + $unknownQty, 4);
    }
}
