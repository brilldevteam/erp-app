<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): capital work in progress. Kept apart from the Assets module, so it
 * is never depreciated; capitalisation is a preview only until the rule is approved.
 */
class CwipProject extends Model
{
    public const STATUSES = ['under_construction' => 'Under construction', 'ready' => 'Ready to capitalise', 'capitalised' => 'Capitalised', 'cancelled' => 'Cancelled'];

    protected $fillable = [
        'number', 'name', 'cwip_account_id', 'asset_account_id', 'asset_category_id', 'expected_completion_date', 'status',
        'cancel_reason', 'cancelled_at', 'notes', 'creator_id', 'created_by',
        // D4a capitalisation link and undo record.
        'in_service_date', 'capitalisation_journal_id', 'asset_id', 'capitalised_amount', 'capitalised_by', 'capitalised_at',
        'undo_journal_id', 'undo_reason', 'undone_by', 'undone_at',
    ];

    protected $casts = [
        'expected_completion_date' => 'date:Y-m-d',
        'cancelled_at' => 'datetime',
        'in_service_date' => 'date:Y-m-d',
        'capitalised_at' => 'datetime',
        'undone_at' => 'datetime',
    ];

    public function costs()
    {
        return $this->hasMany(CwipCost::class, 'project_id');
    }
}
