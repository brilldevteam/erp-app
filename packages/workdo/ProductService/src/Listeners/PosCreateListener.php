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
                // Finance phase 2 E1b (PROVISIONAL, shadow): the sold item leaves at the average.
                app(\Workdo\ProductService\Services\StockCosting::class)->out((int) $posSale->created_by, (int) $item->product_id, (int) $posSale->warehouse_id, (float) $item->quantity,
                    'pos', (int) $posSale->id, 'item:'.$item->id.':w'.$posSale->warehouse_id, (string) ($posSale->pos_date ?? now()->toDateString()));
            }
        }
        // Finance phase 2 E1d (PROVISIONAL): with the cost history authoritative, cost of sales is posted here, after
        // the stock and its cost history are written in the same transaction, from the stored cost.
        if (Module_is_active('Account') && \Workdo\ProductService\Services\StockCosting::authoritative((int) $posSale->created_by)) {
            app(\Workdo\Account\Services\JournalService::class)->createPosCOGSJournal($posSale);
        }
    }
}
