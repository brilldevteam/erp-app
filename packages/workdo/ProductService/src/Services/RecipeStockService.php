<?php

namespace Workdo\ProductService\Services;

use RuntimeException;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * Bill of Materials: what a menu item uses, what that costs, and taking it out of stock when it is sold.
 */
class RecipeStockService
{
    public function recipeFor(int $productId): ?Recipe
    {
        return Recipe::with('items.ingredient.unitRelation')
            ->where('product_id', $productId)
            ->where('is_active', true)
            ->has('items')
            ->first();
    }

    /**
     * What making $portions of the recipe takes out of stock, in the unit each raw material is stocked in.
     *
     * @return array<int, array{ingredient: ProductServiceItem, quantity: float, unit: ?string, unit_cost: float, cost: float}>
     */
    public function requirements(Recipe $recipe, float $portions = 1.0): array
    {
        $yield = (float) $recipe->yield_quantity > 0 ? (float) $recipe->yield_quantity : 1.0;
        $lines = [];

        foreach ($recipe->items as $line) {
            $ingredient = $line->ingredient;
            $stockUnit = $ingredient->unitRelation?->unit_name;

            $perRun = (float) $line->quantity * (1 + (float) $line->waste_percent / 100);
            $quantity = round($perRun * UnitConverter::factor($line->unit, $stockUnit) * $portions / $yield, 4);
            $unitCost = (float) $ingredient->purchase_price;

            $lines[] = [
                'ingredient' => $ingredient,
                'quantity' => $quantity,
                'unit' => $stockUnit,
                'unit_cost' => $unitCost,
                'cost' => round($quantity * $unitCost, 4),
            ];
        }

        return $lines;
    }

    public function costPerPortion(Recipe $recipe): float
    {
        return round(array_sum(array_column($this->requirements($recipe, 1.0), 'cost')), 4);
    }

    /** How many portions the warehouse can still make with the raw materials it holds. */
    public function availablePortions(Recipe $recipe, int $warehouseId): int
    {
        $lines = $this->requirements($recipe, 1.0);
        if (!$lines) {
            return 0;
        }

        $stock = WarehouseStock::where('warehouse_id', $warehouseId)
            ->whereIn('product_id', array_map(fn ($l) => $l['ingredient']->id, $lines))
            ->pluck('quantity', 'product_id');

        $portions = PHP_INT_MAX;
        foreach ($lines as $line) {
            if ($line['quantity'] <= 0) {
                continue;
            }
            $portions = min($portions, (int) floor(((float) ($stock[$line['ingredient']->id] ?? 0) + 0.00001) / $line['quantity']));
        }

        return $portions === PHP_INT_MAX ? 0 : max($portions, 0);
    }

    /**
     * Takes the raw materials of every recipe item in the sale out of the warehouse and records each movement.
     * Throws when a raw material would run out, so the surrounding sale is not saved.
     *
     * @return array<int, int> ids of the sold items that were handled through a recipe
     */
    public function consumeForPosSale($posSale): array
    {
        $handled = [];

        foreach ($posSale->items()->get() as $saleItem) {
            $recipe = $this->recipeFor($saleItem->product_id);
            if (!$recipe) {
                continue;
            }

            foreach ($this->requirements($recipe, (float) $saleItem->quantity) as $position => $line) {
                $stock = WarehouseStock::where('warehouse_id', $posSale->warehouse_id)
                    ->where('product_id', $line['ingredient']->id)
                    ->lockForUpdate()
                    ->first();

                if (!$stock || (float) $stock->quantity + 0.00001 < $line['quantity']) {
                    throw new RuntimeException(__('Not enough :item in stock for :menu (needs :need :unit, has :have).', [
                        'item' => $line['ingredient']->name,
                        'menu' => $recipe->product->name ?? '',
                        'need' => rtrim(rtrim(number_format($line['quantity'], 4, '.', ''), '0'), '.'),
                        'unit' => $line['unit'] ?? '',
                        'have' => rtrim(rtrim(number_format((float) ($stock->quantity ?? 0), 4, '.', ''), '0'), '.'),
                    ]));
                }

                $stock->decrement('quantity', $line['quantity']);
                // Finance phase 2 E1b (PROVISIONAL, shadow): each raw material leaves at the average, keyed by sale line and position.
                app(\Workdo\ProductService\Services\StockCosting::class)->out((int) $posSale->created_by, (int) $line['ingredient']->id, (int) $posSale->warehouse_id, (float) $line['quantity'],
                    'pos', (int) $posSale->id, 'ing:'.$saleItem->id.':'.$position, (string) ($posSale->pos_date ?? now()->toDateString()));

                StockMovement::create([
                    'product_id' => $line['ingredient']->id,
                    'warehouse_id' => $posSale->warehouse_id,
                    'quantity' => -$line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'total_cost' => $line['cost'],
                    'movement_type' => 'pos_sale',
                    'reference_type' => 'pos',
                    'reference_id' => $posSale->id,
                    'source_product_id' => $saleItem->product_id,
                    'source_quantity' => $saleItem->quantity,
                    'movement_date' => $posSale->pos_date ?? now()->toDateString(),
                    'creator_id' => $posSale->creator_id,
                    'created_by' => $posSale->created_by,
                ]);
            }

            $handled[] = $saleItem->product_id;
        }

        return $handled;
    }

    /**
     * Puts the raw materials a POS sale used back into the warehouse (for a voided sale) and records each return.
     *
     * @return array<int, int> ids of the sold items whose stock was restored through their recipe
     */
    public function restoreForPosSale($posSale, string $reason = ''): array
    {
        $movements = StockMovement::where('reference_type', 'pos')
            ->where('reference_id', $posSale->id)
            ->where('movement_type', 'pos_sale')
            ->lockForUpdate()
            ->get();

        foreach ($movements as $movement) {
            $stock = WarehouseStock::firstOrCreate(
                ['warehouse_id' => $movement->warehouse_id, 'product_id' => $movement->product_id],
                ['quantity' => 0]
            );
            $stock->increment('quantity', abs((float) $movement->quantity));

            StockMovement::create([
                'product_id' => $movement->product_id,
                'warehouse_id' => $movement->warehouse_id,
                'quantity' => abs((float) $movement->quantity),
                'unit_cost' => $movement->unit_cost,
                'total_cost' => $movement->total_cost,
                'movement_type' => 'pos_void',
                'reason' => 'Sale voided',
                'notes' => $reason ?: null,
                'reference_type' => 'pos',
                'reference_id' => $posSale->id,
                'source_product_id' => $movement->source_product_id,
                'source_quantity' => $movement->source_quantity,
                'movement_date' => now()->toDateString(),
                'creator_id' => \Illuminate\Support\Facades\Auth::id(),
                'created_by' => $movement->created_by,
            ]);
        }

        return $movements->pluck('source_product_id')->unique()->map(fn ($id) => (int) $id)->all();
    }

    /** Cost of goods sold for a POS sale: recipe cost for recipe items, the item's purchase price for the rest. */
    public function saleCost($posSale): float
    {
        $total = 0.0;

        foreach ($posSale->items as $saleItem) {
            $recipe = $this->recipeFor($saleItem->product_id);
            if ($recipe) {
                $total += $this->costPerPortion($recipe) * (float) $saleItem->quantity;
            } elseif ($saleItem->product) {
                $total += (float) $saleItem->product->purchase_price * (float) $saleItem->quantity;
            }
        }

        return round($total, 2);
    }
}
