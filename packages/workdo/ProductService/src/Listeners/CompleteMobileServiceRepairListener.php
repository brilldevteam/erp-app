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

        foreach ($parts as $part) {
            $productId = $part['product_id'] ?? null;
            $quantity  = (float) ($part['quantity'] ?? 1);

            if (!$productId || $quantity <= 0) {
                continue;
            }

            $stock = WarehouseStock::where('product_id', $productId)
                ->where('quantity', '>=', $quantity)
                ->first();

            if (!$stock) {
                $stock = WarehouseStock::where('product_id', $productId)->first();
            }

            if ($stock) {
                $stock->decrement('quantity', $quantity);
            }
        }
    }
}
