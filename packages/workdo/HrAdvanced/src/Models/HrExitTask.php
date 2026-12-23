<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrExitTask extends Model
{
    use BelongsToCompany;

    public const KINDS = ['clearance_section', 'authority_report', 'handover_note', 'manual'];
    public const STATUSES = ['open', 'done', 'cancelled'];

    protected $table = 'hra_exit_tasks';

    protected $fillable = [
        'exit_case_id', 'kind', 'task_key', 'section', 'title', 'due_date', 'status', 'completed_at', 'completed_by', 'completed_note', 'assigned_user_id',
    ];

    protected $casts = ['due_date' => 'date:Y-m-d', 'completed_at' => 'datetime'];

    public function exitCase()
    {
        return $this->belongsTo(HrExitCase::class, 'exit_case_id');
    }

    public function isOverdue(): bool
    {
        return $this->status === 'open' && $this->due_date !== null && $this->due_date->lt(now()->startOfDay());
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
