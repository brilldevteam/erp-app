<?php

namespace Workdo\ProductService\Listeners;

use App\Events\PostPurchaseInvoice;
use Workdo\ProductService\Models\WarehouseStock;

class PostPurchaseInvoiceListener
{
    public function handle(PostPurchaseInvoice $event)
    {
        $purchaseInvoice = $event->purchaseInvoice;
        if (!$purchaseInvoice->warehouse_id) {
            return;
        }

        // A line typed without a product (for example freight) has no stock.
        foreach ($purchaseInvoice->items()->whereNotNull('product_id')->get() as $item) {
            $stock = WarehouseStock::where('warehouse_id', $purchaseInvoice->warehouse_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();
            if ($stock) {
                $stock->increment('quantity', $item->quantity);
            } else {
                WarehouseStock::create([
                    'warehouse_id' => $purchaseInvoice->warehouse_id,
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity
                ]);
            }
        }
    }
}
