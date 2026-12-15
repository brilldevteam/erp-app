<?php

namespace Workdo\Assets\Models;

use Illuminate\Database\Eloquent\Model;

/** A sold or scrapped asset. Active while active_asset_id is filled; an undone disposal stays as history. */
class AssetDisposal extends Model
{
    protected $fillable = [
        'asset_id', 'active_asset_id', 'disposal_date', 'disposal_type', 'proceeds', 'reason',
        'voided_at', 'voided_by', 'creator_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'disposal_date' => 'date:Y-m-d',
            'proceeds' => 'decimal:2',
            'voided_at' => 'datetime',
        ];
    }

    public function asset()
    {
        return $this->belongsTo(Asset::class);
    }
}
