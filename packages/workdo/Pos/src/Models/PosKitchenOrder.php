<?php

namespace Workdo\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PosKitchenOrder extends Model
{
    public const OPEN = 'open';
    public const PAID = 'paid';
    public const CANCELLED = 'cancelled';

    protected $fillable = ['order_number', 'pos_table_id', 'status', 'notes', 'pos_id', 'creator_id', 'created_by'];

    public function table(): BelongsTo
    {
        return $this->belongsTo(PosTable::class, 'pos_table_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosKitchenOrderItem::class, 'kitchen_order_id');
    }

    public static function nextNumber(int $companyId): string
    {
        return \App\Support\DocumentNumber::next(self::where('created_by', $companyId), 'order_number', '#KOT', 5);
    }
}
