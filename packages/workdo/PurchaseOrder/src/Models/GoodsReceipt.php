<?php

namespace Workdo\PurchaseOrder\Models;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;

/** What arrived against an issued purchase order (type receipt), or went back (type return). */
class GoodsReceipt extends Model
{
    protected $guarded = [];
    protected $casts = ['receipt_date' => 'date:Y-m-d', 'received_at' => 'datetime', 'cancelled_at' => 'datetime', 'stock_moved' => 'boolean'];

    public function purchaseOrder() { return $this->belongsTo(PurchaseOrder::class); }
    public function returnOf() { return $this->belongsTo(self::class, 'return_of_id'); }
    public function returns() { return $this->hasMany(self::class, 'return_of_id'); }
    public function items() { return $this->hasMany(GoodsReceiptItem::class); }
    public function vendor() { return $this->belongsTo(User::class, 'vendor_id'); }
    public function warehouse() { return $this->belongsTo(Warehouse::class); }
    public function creator() { return $this->belongsTo(User::class, 'creator_id'); }
    public function receiver() { return $this->belongsTo(User::class, 'received_by'); }

    public function isReturn(): bool { return $this->type === 'return'; }
}
