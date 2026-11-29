<?php

namespace Workdo\ProductService\Listeners;

use Workdo\Pos\Events\CreatePos;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\RecipeStockService;

class PosCreateListener
{
    public function __construct(private RecipeStockService $recipes)
    {
    }

    public function handle(CreatePos $event)
    {
        $posSale = $event->posSale;

        // Menu items with a recipe take their raw materials out of stock (and fail the sale if one runs out).
        $handled = $this->recipes->consumeForPosSale($posSale);

        // Everything else is stocked as itself.
        foreach ($posSale->items()->get() as $item) {
            if (in_array($item->product_id, $handled, true)) {
                continue;
            }

            $stock = WarehouseStock::where('warehouse_id', $posSale->warehouse_id)
                ->where('product_id', $item->product_id)
                ->first();
            if ($stock) {
                $stock->decrement('quantity', $item->quantity);
            }
        }
    }
}
