<?php

namespace Workdo\ProductService\Listeners;

use App\Events\ApprovePurchaseReturn;
use Workdo\ProductService\Models\WarehouseStock;

class ApprovePurchaseReturnListener
{
    public function handle(ApprovePurchaseReturn $event)
    {
        $return = $event->return;
        // Finance phase 2 E1a (PROVISIONAL, shadow): returned goods leave at the cost their bill line brought them in.
        $company = (int) $return->created_by;
        $costing = \Workdo\ProductService\Services\StockCosting::enabled($company) ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
        foreach ($return->items()->get() as $item) {
            $stock = WarehouseStock::where('warehouse_id', $return->warehouse_id)
                ->where('product_id', $item->product_id)
                ->first();
            if ($stock) {
                $stock->decrement('quantity', $item->return_quantity);
                if ($costing) {
                    $cost = $item->original_invoice_item_id ? $costing->inCost($company, 'purchase_invoice', (int) $return->original_invoice_id, 'item:'.$item->original_invoice_item_id) : null;
                    $costing->out($company, (int) $item->product_id, (int) $return->warehouse_id, (float) $item->return_quantity, 'purchase_return', (int) $return->id,
                        'item:'.$item->id, (string) ($return->return_date ?? now()->toDateString()), $cost);
                }
            }
        }
    }
}
