<?php

namespace Workdo\ProductService\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * Manual stock changes (stock count corrections, wastage, spillage, new stock). Every change is recorded
 * as a stock movement with its reason, so the quantity on hand can always be explained.
 */
class StockAdjustmentService
{
    public const TYPES = ['increase', 'decrease', 'set'];

    public const REASONS = [
        'Stock count correction',
        'Wastage',
        'Spillage',
        'Expired',
        'Damaged',
        'Stock received',
        'Other',
    ];

    public function adjust(ProductServiceItem $product, int $warehouseId, string $type, float $quantity, string $reason, ?string $notes = null, ?string $date = null): StockMovement
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new RuntimeException(__('Unknown adjustment type.'));
        }
        if ($quantity < 0 || ($type !== 'set' && $quantity == 0)) {
            throw new RuntimeException(__('Enter a quantity greater than zero.'));
        }

        return DB::transaction(function () use ($product, $warehouseId, $type, $quantity, $reason, $notes, $date) {
            $stock = WarehouseStock::where('product_id', $product->id)
                ->where('warehouse_id', $warehouseId)
                ->lockForUpdate()
                ->first();
            $current = (float) ($stock->quantity ?? 0);

            $new = match ($type) {
                'increase' => $current + $quantity,
                'decrease' => $current - $quantity,
                'set' => $quantity,
            };

            if ($new < -0.00001) {
                throw new RuntimeException(__('Only :have is in stock, so :need cannot be taken out.', [
                    'have' => rtrim(rtrim(number_format($current, 4, '.', ''), '0'), '.') ?: '0',
                    'need' => rtrim(rtrim(number_format($quantity, 4, '.', ''), '0'), '.'),
                ]));
            }

            $new = round(max($new, 0), 4);
            $change = round($new - $current, 4);

            if ($stock) {
                $stock->update(['quantity' => $new]);
            } else {
                WarehouseStock::create(['product_id' => $product->id, 'warehouse_id' => $warehouseId, 'quantity' => $new]);
            }

            $unitCost = (float) $product->purchase_price;

            $movement = app(AuditTrail::class)->created(fn () => StockMovement::create([
                'product_id' => $product->id,
                'warehouse_id' => $warehouseId,
                'quantity' => $change,
                'unit_cost' => $unitCost,
                'total_cost' => round(abs($change) * $unitCost, 4),
                'movement_type' => 'adjustment',
                'reason' => $reason,
                'notes' => $notes,
                'movement_date' => $date ?: now()->toDateString(),
                'creator_id' => Auth::id(),
                'created_by' => $product->created_by,
            ]));
            // Finance phase 2 E1a (PROVISIONAL, shadow): an increase has no real cost (the purchase price is a guess), so its
            // units are unknown; a decrease leaves at the average.
            $costing = app(StockCosting::class);
            $day = $date ?: now()->toDateString();
            $change > 0
                ? $costing->in((int) $product->created_by, (int) $product->id, $warehouseId, $change, null, 'stock_adjustment', (int) $movement->id, null, $day)
                : $costing->out((int) $product->created_by, (int) $product->id, $warehouseId, -$change, 'stock_adjustment', (int) $movement->id, null, $day);

            return $movement;
        });
    }
}
