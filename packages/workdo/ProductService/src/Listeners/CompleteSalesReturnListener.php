<?php

namespace Workdo\ProductService\Listeners;

use App\Events\CompleteSalesReturn;
use Workdo\ProductService\Models\WarehouseStock;

class CompleteSalesReturnListener
{
    public function handle(CompleteSalesReturn $event)
    {
        $salesReturn = $event->salesReturn;

        if (!$salesReturn->warehouse_id) {
            return;
        }

        // Finance phase 2 E1a (PROVISIONAL, shadow): returned goods come back at the cost they left with on the invoice
        // line; without that link the cost is unknown, never invented.
        $company = (int) $salesReturn->created_by;
        $costing = \Workdo\ProductService\Services\StockCosting::enabled($company) ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
        foreach ($salesReturn->items()->get() as $item) {
            if ($costing) {
                $cost = $item->original_invoice_item_id ? $costing->outCost($company, 'sales_invoice', (int) $salesReturn->original_invoice_id, 'item:'.$item->original_invoice_item_id.':') : null;
                $costing->in($company, (int) $item->product_id, (int) $salesReturn->warehouse_id, (float) $item->return_quantity, $cost, 'sales_return', (int) $salesReturn->id,
                    'item:'.$item->id, (string) ($salesReturn->return_date ?? now()->toDateString()));
            }
            $stock = WarehouseStock::where('warehouse_id', $salesReturn->warehouse_id)
                ->where('product_id', $item->product_id)
                ->first();
            if ($stock) {
                $stock->increment('quantity', $item->return_quantity);
            } else {
                WarehouseStock::create([
                    'warehouse_id' => $salesReturn->warehouse_id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->return_quantity
                ]);
            }
        }
    }
}
