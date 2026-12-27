<?php

namespace Workdo\PurchaseOrder\Models;

use Illuminate\Database\Eloquent\Model;

class GoodsReceiptItem extends Model
{
    protected $guarded = [];
    protected $casts = ['quantity' => 'decimal:4', 'unit_price' => 'decimal:4'];

    public function receipt() { return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id'); }
    public function orderItem() { return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id'); }
    public function returnOf() { return $this->belongsTo(self::class, 'return_of_item_id'); }
}
