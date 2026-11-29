<?php

namespace Workdo\ProductService\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockMovement extends Model
{
    protected $fillable = [
        'product_id', 'warehouse_id', 'quantity', 'unit_cost', 'total_cost', 'movement_type', 'reason', 'notes',
        'reference_type', 'reference_id', 'source_product_id', 'source_quantity', 'movement_date',
        'creator_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_cost' => 'decimal:6',
            'total_cost' => 'decimal:4',
            'source_quantity' => 'decimal:4',
            'movement_date' => 'date',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(ProductServiceItem::class, 'product_id');
    }

    public function sourceProduct(): BelongsTo
    {
        return $this->belongsTo(ProductServiceItem::class, 'source_product_id');
    }
}
