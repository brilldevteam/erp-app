<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/**
 * In-app work alert (hra:work-alerts): clearance task overdue, contract ending, loan instalments in arrears.
 * The row is the notification; unique (company, kind, source, recipient type, recipient, threshold) means a threshold is never alerted twice.
 */
class HrWorkAlert extends Model
{
    use BelongsToCompany;

    public const KINDS = ['clearance_overdue', 'contract_end', 'probation_end', 'loan_arrears', 'exit_clearance_due'];
    public const RECIPIENTS = ['hr', 'employee', 'superior', 'department_head'];

    protected $table = 'hra_work_alerts';

    protected $fillable = ['kind', 'employee_id', 'source_type', 'source_id', 'recipient_type', 'recipient_user_id', 'threshold_key', 'payload', 'sent_at', 'read_at'];

    protected $casts = ['payload' => 'array', 'sent_at' => 'datetime', 'read_at' => 'datetime'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
