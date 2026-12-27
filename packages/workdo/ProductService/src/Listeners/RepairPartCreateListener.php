<?php

namespace Workdo\ProductService\Listeners;

use Workdo\RepairManagementSystem\Events\UpdateRepairOrderSteps;
use Workdo\ProductService\Models\WarehouseStock;

class RepairPartCreateListener
{
    public function handle(UpdateRepairOrderSteps $event)
    {
        if ($event->response != 4) {
            return;
        }

        // Finance phase 2 E1b (PROVISIONAL): with inventory costing on, parts come from a known warehouse and leave at the average.
        $costing = app(\Workdo\ProductService\Services\StockCosting::class);
        $company = (int) ($event->repair_order_request->created_by ?? 0);
        foreach ($event->repair_order_request->repairParts()->get() as $part) {
            $stock = $costing->partsStock($company, (int) $part->product_id, (float) $part->quantity);

            if ($stock) {
                $stock->decrement('quantity', $part->quantity);
                $costing->out($company, (int) $part->product_id, (int) $stock->warehouse_id, (float) $part->quantity, 'repair_order', (int) $event->repair_order_request->id,
                    'part:'.$part->id, now()->toDateString());
            }
        }
    }
}
