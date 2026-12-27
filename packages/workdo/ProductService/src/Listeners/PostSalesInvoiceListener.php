<?php

namespace Workdo\ProductService\Listeners;

use App\Events\PostSalesInvoice;
use Workdo\ProductService\Models\WarehouseStock;

class PostSalesInvoiceListener
{
    public function handle(PostSalesInvoice $event)
    {
        $salesInvoice = $event->salesInvoice;

        if ($salesInvoice->type !== 'product') {
            return;
        }

        // Finance phase 2 E1a (PROVISIONAL, shadow): each warehouse deduction leaves at the average and keeps that cost.
        $company = (int) $salesInvoice->created_by;
        $costing = \Workdo\ProductService\Services\StockCosting::enabled($company) ? app(\Workdo\ProductService\Services\StockCosting::class) : null;
        $date = (string) ($salesInvoice->invoice_date ?? now()->toDateString());

        // A line typed without a product (for example delivery) has no stock.
        foreach ($salesInvoice->items()->whereNotNull('product_id')->get() as $item) {
            $stocks = WarehouseStock::query()
                ->where('product_id', $item->product_id)
                ->when($salesInvoice->warehouse_id, fn ($query) => $query->where('warehouse_id', $salesInvoice->warehouse_id))
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $required = (float) $item->quantity;
            $available = (float) $stocks->sum('quantity');

            if ($available < $required) {
                throw new \RuntimeException(__('Insufficient stock for one or more invoice items.'));
            }

            foreach ($stocks as $stock) {
                if ($required <= 0) {
                    break;
                }

                $deduction = min((float) $stock->quantity, $required);
                if ($deduction > 0) {
                    $stock->decrement('quantity', $deduction);
                    $required -= $deduction;
                    $costing?->out($company, (int) $item->product_id, (int) $stock->warehouse_id, $deduction, 'sales_invoice', (int) $salesInvoice->id,
                        'item:'.$item->id.':w'.$stock->warehouse_id, $date);
                }
            }
        }
        // Finance phase 2 E1d (PROVISIONAL): with the cost history authoritative, cost of sales is posted here, after
        // the stock and its cost history are written in the same transaction, from the stored cost.
        if (Module_is_active('Account') && \Workdo\ProductService\Services\StockCosting::authoritative((int) $salesInvoice->created_by)) {
            app(\Workdo\Account\Services\JournalService::class)->createSalesCOGSJournal($salesInvoice);
        }
    }
}
