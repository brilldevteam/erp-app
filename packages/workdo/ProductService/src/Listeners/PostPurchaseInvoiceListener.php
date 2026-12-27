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

        // Finance phase 2 D1a (PROVISIONAL, off unless switched on): a part matched to a goods receipt came into stock on that receipt.
        $matched = [];
        if (class_exists(\Workdo\PurchaseOrder\Services\GrniPosting::class)) {
            $grni = app(\Workdo\PurchaseOrder\Services\GrniPosting::class);
            $grni->billMatches($purchaseInvoice);
            $matched = $grni->matchedQuantities($purchaseInvoice->id);
        }

        // Finance phase 2 E1a (PROVISIONAL, shadow): each stock line comes in at its share of the posted bill debit.
        $company = (int) $purchaseInvoice->created_by;
        $costing = \Workdo\ProductService\Services\StockCosting::enabled($company) ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
        $values = $costing ? app(\Workdo\Account\Services\JournalService::class)->purchaseLineValues($purchaseInvoice) : [];

        // A line typed without a product (for example freight) has no stock.
        foreach ($purchaseInvoice->items()->whereNotNull('product_id')->get() as $item) {
            $quantity = round((float) $item->quantity - ($matched[$item->id] ?? 0), 4);
            if ($quantity <= 0) {
                continue;
            }
            if ($costing && (float) $item->quantity > 0) {
                $costing->in($company, (int) $item->product_id, (int) $purchaseInvoice->warehouse_id, $quantity,
                    isset($values[$item->id]) ? round($values[$item->id] / (float) $item->quantity, 6) : null,
                    'purchase_invoice', (int) $purchaseInvoice->id, 'item:'.$item->id, (string) ($purchaseInvoice->invoice_date ?? now()->toDateString()));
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
        // Finance phase 2 E1b (PROVISIONAL, shadow): matched receipt units are re-costed to the bill price.
        if ($costing) {
            $costing->trueUp($company, $purchaseInvoice, $values);
        }
    }
}
