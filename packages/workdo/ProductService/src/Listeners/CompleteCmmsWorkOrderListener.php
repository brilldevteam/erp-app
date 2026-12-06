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

        foreach ($parts as $part) {
            $stock = WarehouseStock::where('product_id', $part->part_id)
                ->where('quantity', '>=', $part->quantity)
                ->first();

            if ($stock) {
                $stock->decrement('quantity', $part->quantity);
            }
        }
    }
}
