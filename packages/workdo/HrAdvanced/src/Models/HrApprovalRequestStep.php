<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Snapshot of one chain step for one round of a request, with who may act on it and what happened. */
class HrApprovalRequestStep extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['waiting', 'pending', 'approved', 'rejected', 'returned', 'skipped', 'cancelled'];

    protected $table = 'hra_approval_request_steps';

    protected $fillable = [
        'approval_request_id', 'round', 'step_id', 'position', 'name_en', 'name_ar', 'kind', 'form_section', 'approver_type',
        'approver_role_id', 'approver_user_id', 'assignee_user_ids', 'is_fallback', 'status', 'activated_at', 'due_at',
        'reminded_at', 'escalated_at', 'escalation_user_id', 'escalated_to_user_id', 'acted_by_user_id', 'on_behalf_of_user_id',
        'acted_at', 'comment',
    ];

    protected $casts = [
        'assignee_user_ids' => 'array', 'is_fallback' => 'boolean', 'round' => 'integer', 'position' => 'integer',
        'activated_at' => 'datetime', 'due_at' => 'datetime', 'reminded_at' => 'datetime', 'escalated_at' => 'datetime', 'acted_at' => 'datetime',
    ];

    public function approvalRequest()
    {
        return $this->belongsTo(HrApprovalRequest::class, 'approval_request_id');
    }

    public function assignees()
    {
        return $this->hasMany(HrApprovalStepAssignee::class, 'request_step_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
