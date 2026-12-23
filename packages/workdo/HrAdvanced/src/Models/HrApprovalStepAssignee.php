<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Who may act on a request step (indexable mirror of assignee_user_ids). source: resolved | escalated. */
class HrApprovalStepAssignee extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_approval_step_assignees';

    protected $fillable = ['request_step_id', 'user_id', 'source'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
