<?php

namespace Workdo\ProductService\Listeners;

use Workdo\ProductService\Models\WarehouseStock;
use Workdo\Retainer\Events\ConvertSalesRetainer;

class ConvertSalesRetainerListener
{
    public function handle(ConvertSalesRetainer $event)
    {
        $salesInvoice = $event->invoice;

        if ($salesInvoice->type === 'product') {
            foreach ($salesInvoice->items()->get() as $item) {
                $stock = WarehouseStock::where('warehouse_id', $salesInvoice->warehouse_id)
                    ->where('product_id', $item->product_id)
                    ->first();
                if ($stock) {
                    $stock->decrement('quantity', $item->quantity);
                    // Finance phase 2 E1b (PROVISIONAL, shadow): same key as invoice posting, so it is recorded once.
                    app(\Workdo\ProductService\Services\StockCosting::class)->out((int) $salesInvoice->created_by, (int) $item->product_id, (int) $salesInvoice->warehouse_id, (float) $item->quantity,
                        'sales_invoice', (int) $salesInvoice->id, 'item:'.$item->id.':w'.$salesInvoice->warehouse_id, (string) ($salesInvoice->invoice_date ?? now()->toDateString()));
                }
            }
            // Finance phase 2 E1d (PROVISIONAL): with the cost history authoritative, cost of sales is posted here, after
            // the stock and its cost history are written in the same transaction, from the stored cost.
            if (Module_is_active('Account') && \Workdo\ProductService\Services\StockCosting::authoritative((int) $salesInvoice->created_by)) {
                app(\Workdo\Account\Services\JournalService::class)->createSalesCOGSJournal($salesInvoice);
            }
        }
    }
}
