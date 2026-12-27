<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** In-app notification row for the approval inbox. type: assigned | reminder | escalated | returned | approved | rejected. */
class HrApprovalNotification extends Model
{
    use BelongsToCompany;

    public const TYPES = ['assigned', 'reminder', 'escalated', 'returned', 'approved', 'rejected'];

    protected $table = 'hra_approval_notifications';

    protected $fillable = ['user_id', 'approval_request_id', 'request_step_id', 'type', 'read_at'];

    protected $casts = ['read_at' => 'datetime'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
