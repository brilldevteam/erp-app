<?php

namespace Workdo\ProductService\Listeners;

use Workdo\CMMS\Events\CompleteWorkOrderTask;
use Workdo\CMMS\Models\WorkOrderPart;
use Workdo\ProductService\Models\WarehouseStock;

class CompleteCmmsWorkOrderListener
{
    public function handle(CompleteWorkOrderTask $event): void
    {
        if ((int) $event->workorder->status !== 2) {
            return;
        }

        $parts = WorkOrderPart::where('work_order_id', $event->workorder->id)->get();

        // Finance phase 2 E1b (PROVISIONAL): with inventory costing on, parts come from a known warehouse and leave at the average.
        $costing = app(\Workdo\ProductService\Services\StockCosting::class);
        $company = (int) ($event->workorder->created_by ?? 0);
        foreach ($parts as $part) {
            $stock = $costing->partsStock($company, (int) $part->part_id, (float) $part->quantity);

            if ($stock) {
                $stock->decrement('quantity', $part->quantity);
                $costing->out($company, (int) $part->part_id, (int) $stock->warehouse_id, (float) $part->quantity, 'cmms_work_order', (int) $event->workorder->id,
                    'part:'.$part->id, now()->toDateString());
            }
        }
    }
}
