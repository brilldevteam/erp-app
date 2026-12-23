<?php

namespace Workdo\ProductService\Models;

use Illuminate\Database\Eloquent\Model;

/** One product on a stock count: the counted quantity, and at approval the stock on hand, difference and value. */
class StockCountLine extends Model
{
    protected $guarded = [];

    public function count() { return $this->belongsTo(StockCount::class, 'stock_count_id'); }
    public function product() { return $this->belongsTo(ProductServiceItem::class, 'product_id'); }
}
