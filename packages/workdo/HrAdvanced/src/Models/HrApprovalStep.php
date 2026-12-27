<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** One step of a chain. Steps with the same position run in parallel. */
class HrApprovalStep extends Model
{
    use BelongsToCompany;

    public const KINDS = ['approve', 'checklist'];
    public const APPROVER_TYPES = ['role', 'direct_superior', 'department_head', 'fixed_user'];

    protected $table = 'hra_approval_steps';

    protected $fillable = [
        'chain_id', 'position', 'name_en', 'name_ar', 'kind', 'form_section', 'approver_type', 'role_id', 'user_id',
        'condition', 'escalation_user_id', 'is_placeholder',
    ];

    protected $casts = ['condition' => 'array', 'is_placeholder' => 'boolean', 'position' => 'integer'];

    public function chain()
    {
        return $this->belongsTo(HrApprovalChain::class, 'chain_id');
    }

    /** A role step without a role, or a fixed-user step without a user: HR has not set the approver yet. */
    public function approverMissing(): bool
    {
        return ($this->approver_type === 'role' && !$this->role_id) || ($this->approver_type === 'fixed_user' && !$this->user_id);
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
