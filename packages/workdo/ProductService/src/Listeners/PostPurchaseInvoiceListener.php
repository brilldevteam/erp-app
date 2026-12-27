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

        // Shakir Part C stage C2 (PROVISIONAL, off unless switched on): a part that cleared GRNI came into stock on its goods receipt.
        $matched = [];
        if (class_exists(\Workdo\PurchaseOrder\Services\GrniPosting::class)) {
            $grni = app(\Workdo\PurchaseOrder\Services\GrniPosting::class);
            $grni->billMatches($purchaseInvoice);
            $matched = $grni->matchedQuantities($purchaseInvoice->id);
        }

        // A line typed without a product (for example freight) has no stock.
        foreach ($purchaseInvoice->items()->whereNotNull('product_id')->get() as $item) {
            $quantity = round((float) $item->quantity - ($matched[$item->id] ?? 0), 4);
            if ($quantity <= 0) {
                continue;
            }
            $stock = WarehouseStock::where('warehouse_id', $purchaseInvoice->warehouse_id)
                ->where('product_id', $item->product_id)
                ->lockForUpdate()
                ->first();
            if ($stock) {
                $stock->increment('quantity', $quantity);
            } else {
                WarehouseStock::create([
                    'warehouse_id' => $purchaseInvoice->warehouse_id,
                    'product_id' => $item->product_id,
                    'quantity' => $quantity
                ]);
            }
        }
    }
}
