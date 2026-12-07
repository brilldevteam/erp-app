<?php

namespace Workdo\Contract\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

class ContractRenewal extends Model
{
    protected $fillable = [
        'contract_id',
        'start_date',
        'end_date',
        'value',
        'notes',
        'status',
        'created_by',
        'creator_id',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d', // plain date: a UTC time sent back by the page moved it one day
            'end_date' => 'date:Y-m-d',
            'value' => 'decimal:2',
        ];
    }

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }
}