<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrLeaveAlert extends Model
{
    use BelongsToCompany;

    public const TYPES = ['due_back', 'overdue', 'expiry_overlap'];

    protected $table = 'hra_leave_alerts';

    protected $fillable = ['leave_application_id', 'employee_id', 'alert_type', 'ref_id', 'recipient_type', 'recipient_user_id', 'sent_at', 'read_at'];

    protected $casts = ['sent_at' => 'datetime', 'read_at' => 'datetime'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
