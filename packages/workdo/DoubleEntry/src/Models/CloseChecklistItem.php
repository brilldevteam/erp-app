<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S11 (PROVISIONAL): one task finished for one month, with its evidence. Undoing keeps the row. */
class CloseChecklistItem extends Model
{
    // D4c: 'anomaly' (Odoo checklist status) is a finding that needs follow-up; its evidence is the reason. It counts as open.
    public const STATUSES = ['done' => 'Done', 'not_applicable' => 'Not applicable this month', 'anomaly' => 'Anomaly'];

    protected $fillable = ['task_id', 'month', 'task_name', 'status', 'evidence', 'evidence_link', 'month_closed_at_completion', 'completed_by', 'completed_at',
        'undone_at', 'undone_by', 'undo_reason', 'creator_id', 'created_by'];

    protected $casts = [
        'month_closed_at_completion' => 'boolean',
        'completed_at' => 'datetime',
        'undone_at' => 'datetime',
    ];

    public function task()
    {
        return $this->belongsTo(CloseChecklistTask::class, 'task_id');
    }

    public function scopeActive($query)
    {
        return $query->whereNull('undone_at');
    }
}
