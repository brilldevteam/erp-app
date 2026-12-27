<?php

namespace Workdo\ProductService\Listeners;

use Workdo\Pos\Events\CompletePosReturn;
use Workdo\ProductService\Models\WarehouseStock;

class CompletePosReturnListener
{
    public function handle(CompletePosReturn $event)
    {
        $posReturn = $event->return;
        $company = (int) $posReturn->created_by;
        $costing = \Workdo\ProductService\Services\StockCosting::enabled($company) ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
        foreach ($posReturn->items()->get() as $item) {
            // Finance phase 2 E1b (PROVISIONAL, shadow): back at the cost the original POS line left with, else unknown.
            if ($costing) {
                $cost = $item->original_pos_item_id ? $costing->outCost($company, 'pos', (int) $posReturn->original_pos_id, 'item:'.$item->original_pos_item_id.':') : null;
                $costing->in($company, (int) $item->product_id, (int) $posReturn->warehouse_id, (float) $item->return_quantity, $cost, 'pos_return', (int) $posReturn->id,
                    'item:'.$item->id, (string) ($posReturn->return_date ?? now()->toDateString()));
            }
            $stock = WarehouseStock::where('warehouse_id', $posReturn->warehouse_id)
                ->where('product_id', $item->product_id)
                ->first();
            if ($stock) {
                $stock->increment('quantity', $item->return_quantity);
            } else {
                WarehouseStock::create([
                    'warehouse_id' => $posReturn->warehouse_id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->return_quantity,
                    'created_by' => $posReturn->created_by
                ]);
            }
        }
    }
}
