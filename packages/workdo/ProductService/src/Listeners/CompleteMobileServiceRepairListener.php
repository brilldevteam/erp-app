<?php

namespace Workdo\ProductService\Listeners;

use Workdo\MobileServiceManagement\Events\EndMobileServiceRepair;
use Workdo\ProductService\Models\WarehouseStock;

class CompleteMobileServiceRepairListener
{
    public function handle(EndMobileServiceRepair $event): void
    {
        $mobileservicerequest = $event->mobileservicerequest;

        if (!$mobileservicerequest || (int) $mobileservicerequest->is_repair_end !== 1) {
            return;
        }

        $estimateData = is_array($mobileservicerequest->estimate_data)
            ? $mobileservicerequest->estimate_data
            : (is_string($mobileservicerequest->estimate_data) ? json_decode($mobileservicerequest->estimate_data, true) : []);

        $parts = $estimateData['parts'] ?? [];

        if (empty($parts) || !is_array($parts)) {
            return;
        }

        // Finance phase 2 E1b (PROVISIONAL): with inventory costing on, parts come from a known warehouse and leave at the average.
        $costing = app(\Workdo\ProductService\Services\StockCosting::class);
        $company = (int) ($mobileservicerequest->created_by ?? 0);
        foreach ($parts as $index => $part) {
            $productId = $part['product_id'] ?? null;
            $quantity  = (float) ($part['quantity'] ?? 1);

            if (!$productId || $quantity <= 0) {
                continue;
            }

            $stock = $costing->partsStock($company, (int) $productId, $quantity, true);

            if ($stock) {
                $stock->decrement('quantity', $quantity);
                $costing->out($company, (int) $productId, (int) $stock->warehouse_id, $quantity, 'mobile_repair', (int) $mobileservicerequest->id,
                    'part:'.$index, now()->toDateString());
            }
        }
    }
}
