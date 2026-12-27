<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;

/** One request record per form (the form and its approval state in one place). */
class HrFormRequest extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['draft', 'submitted', 'in_approval', 'returned', 'approved', 'rejected', 'cancelled'];
    /** The approval engine owns the request while it is in these states. */
    public const OPEN = ['submitted', 'in_approval'];
    /** States in which the requester may still change the request section. */
    public const EDITABLE = ['draft', 'returned'];
    /** The approval engine subject type. */
    public const SUBJECT = 'form_request';

    protected $table = 'hra_form_requests';

    protected $fillable = [
        'template_id', 'template_version_id', 'number', 'employee_id', 'status', 'data', 'lookup_snapshot', 'leave_application_id',
        'approval_request_id', 'requested_by_user_id', 'submitted_at', 'final_at', 'final_pdf_path', 'cancelled_reason',
    ];

    protected $casts = [
        'data' => 'array',
        'lookup_snapshot' => 'array',
        'submitted_at' => 'datetime',
        'final_at' => 'datetime',
    ];

    public function template()
    {
        return $this->belongsTo(HrFormTemplate::class, 'template_id');
    }

    public function version()
    {
        return $this->belongsTo(HrFormTemplateVersion::class, 'template_version_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function leaveApplication()
    {
        return $this->belongsTo(LeaveApplication::class, 'leave_application_id');
    }

    public function signatures()
    {
        return $this->hasMany(HrSignature::class, 'form_request_id');
    }

    public function attachments()
    {
        return $this->hasMany(HrFormAttachment::class, 'form_request_id');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['approved', 'rejected', 'cancelled'], true);
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
