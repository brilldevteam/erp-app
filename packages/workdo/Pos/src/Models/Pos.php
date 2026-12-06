<?php

namespace Workdo\Pos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;
use App\Models\Warehouse;
use Workdo\Account\Models\Customer;
use Workdo\Pos\Models\PosBillingCounter;

class Pos extends Model
{
    protected $fillable = [
        'sale_number',
        'customer_id',
        'warehouse_id',
        'billing_counter_id',
        'pos_date',
        'status',
        'void_reason',
        'voided_at',
        'voided_by',
        'creator_id',
        'created_by'
    ];

    protected function casts(): array
    {
        return [
            'tax_amount' => 'decimal:2',
            'pos_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function customerDetails(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'user_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function billingCounter(): BelongsTo
    {
        return $this->belongsTo(PosBillingCounter::class, 'billing_counter_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PosItem::class, 'pos_id');
    }

    public function payment()
    {
        return $this->hasOne(PosPayment::class, 'pos_id');
    }

    public function posReturns(): HasMany
    {
        return $this->hasMany(PosReturn::class, 'original_pos_id');
    }

    public static function generateSaleNumber()
    {
        return \App\Support\DocumentNumber::next(self::where('created_by', creatorId()), 'sale_number', '#POS', 5);
    }
}
