<?php

namespace Workdo\Pos\Traits;

use Workdo\Pos\Models\PosDiscount;
use Carbon\Carbon;

trait getDiscountFromTrait
{
    /**
     * Get applicable discount for a product.
     * When several rules apply, the one that takes the most money off this product wins.
     * The POS screen (Pos/Create.tsx) picks the same way, so the receipt and the books agree.
     */
    public function getApplicableDiscount($productId, $quantity = 1, $categoryId = null, $price = null)
    {
        $today = Carbon::today();

        $discounts = PosDiscount::active()
            ->forWorkspace()
            ->where('start_date', '<=', $today)
            ->where('end_date', '>=', $today)
            ->where('min_quantity', '<=', $quantity)
            ->where(function($query) use ($productId, $categoryId) {
                $query->whereHas('products', function($q) use ($productId) {
                    $q->where('product_id', $productId);
                })
                ->orWhere('category_id', $categoryId);
            })
            ->get();

        $price = (float) ($price ?? 0);

        // Biggest discount amount per unit wins; on a tie the lower id (older rule) wins.
        return $discounts->sortBy('id')->sortByDesc(function ($discount) use ($price) {
            return min($this->calculateDiscountAmount($price, $discount), $price);
        })->first();
    }

    /**
     * Calculate discount amount
     */
    public function calculateDiscountAmount($price, $discount)
    {
        if (!$discount) {
            return 0;
        }

        if ($discount->discount_type === 'percentage') {
            return ($price * $discount->discount_value) / 100;
        }

        return $discount->discount_value;
    }
}
