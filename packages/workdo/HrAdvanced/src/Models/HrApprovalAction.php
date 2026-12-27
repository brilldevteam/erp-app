<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Append-only approval log. Rows cannot be updated or deleted through Eloquent. actor_user_id null = the system. */
class HrApprovalAction extends Model
{
    use BelongsToCompany;

    public const ACTIONS = ['submit', 'approve', 'reject', 'return', 'resubmit', 'cancel', 'remind', 'escalate', 'skip'];

    public const UPDATED_AT = null;

    protected $table = 'hra_approval_actions';

    protected $fillable = ['approval_request_id', 'request_step_id', 'round', 'action', 'actor_user_id', 'on_behalf_of_user_id', 'comment', 'ip', 'user_agent'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Approval log rows are immutable.'));
        static::deleting(fn () => throw new \LogicException('Approval log rows are immutable.'));
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
