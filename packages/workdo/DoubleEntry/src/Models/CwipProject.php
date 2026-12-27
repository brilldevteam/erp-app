<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): capital work in progress. Kept apart from the Assets module, so it
 * is never depreciated; capitalisation is a preview only until the rule is approved.
 */
class CwipProject extends Model
{
    public const STATUSES = ['under_construction' => 'Under construction', 'ready' => 'Ready to capitalise', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'number', 'name', 'cwip_account_id', 'asset_account_id', 'asset_category_id', 'expected_completion_date', 'status',
        'cancel_reason', 'cancelled_at', 'notes', 'creator_id', 'created_by',
    ];

    protected $casts = [
        'expected_completion_date' => 'date:Y-m-d',
        'cancelled_at' => 'datetime',
    ];

    public function costs()
    {
        return $this->hasMany(CwipCost::class, 'project_id');
    }
}
