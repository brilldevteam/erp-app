<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;

class HrAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'hra_audit_logs';

    protected $fillable = [
        'employee_id', 'employee_label', 'auditable_type', 'auditable_id', 'field', 'old_value', 'new_value',
        'changed_by', 'ip', 'created_by',
    ];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
