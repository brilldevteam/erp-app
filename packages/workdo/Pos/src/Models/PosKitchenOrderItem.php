<?php

namespace Workdo\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workdo\ProductService\Models\ProductServiceItem;

class PosKitchenOrderItem extends Model
{
    /** Order of a line through the kitchen. `draft` = typed in by the waiter, not sent yet. */
    public const FLOW = ['draft', 'sent', 'preparing', 'ready', 'served'];

    protected $fillable = ['kitchen_order_id', 'product_id', 'quantity', 'notes', 'status', 'sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'quantity' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(PosKitchenOrder::class, 'kitchen_order_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductServiceItem::class, 'product_id');
    }
}
