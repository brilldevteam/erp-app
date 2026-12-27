<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\Auditable;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;
use Workdo\Hrm\Models\LeaveApplication;

/** HR Advanced sidecar of one Hrm leave application (unique per application). */
class HrLeaveDetail extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const STATES = ['requested', 'approved', 'rejected', 'cancelled', 'ended'];
    public const TICKET_OPTIONS = ['none', 'company', 'allowance', 'not_required'];
    public const DELAY_TREATMENTS = ['unpaid', 'annual_balance', 'none'];

    protected $table = 'hra_leave_details';

    /** State and HR/return columns are set by the services only (forceFill), never from request input. */
    protected $fillable = [
        'leave_application_id', 'employee_id', 'kind', 'state', 'policy_id', 'days', 'excess_annual_days',
        'handover_to_employee_id', 'handover_confirmed_at', 'handover_confirmed_by', 'last_working_day', 'destination_country',
        'destination_airport_id', 'address_abroad', 'phone_abroad', 'address_local', 'phone_local', 'ticket_option',
        'ticket_allowance_amount', 'conditions_accepted_at', 'medical_certificate_path', 'medical_certificate_name',
        'undertime_hours', 'with_permission', 'hr_paid_days', 'hr_unpaid_days', 'hr_unpaid_hours', 'hr_eligible_paid_days',
        'hr_override_reason', 'hr_override_by', 'hr_override_at', 'expiry_snapshot', 'actual_return_date', 'delay_days',
        'delay_treatment', 'returned_recorded_by', 'returned_at', 'rejoin_notes', 'rejoin_override_reason',
        'cancelled_at', 'cancelled_by', 'cancel_reason', 'is_imported',
    ];

    protected $casts = [
        'days' => 'decimal:2',
        'excess_annual_days' => 'decimal:2',
        'ticket_allowance_amount' => 'decimal:2',
        'undertime_hours' => 'decimal:2',
        'with_permission' => 'boolean',
        'hr_paid_days' => 'decimal:2',
        'hr_unpaid_days' => 'decimal:2',
        'hr_unpaid_hours' => 'decimal:2',
        'hr_eligible_paid_days' => 'decimal:2',
        'delay_days' => 'decimal:2',
        'last_working_day' => 'date:Y-m-d',
        'actual_return_date' => 'date:Y-m-d',
        'handover_confirmed_at' => 'datetime',
        'conditions_accepted_at' => 'datetime',
        'hr_override_at' => 'datetime',
        'returned_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'expiry_snapshot' => 'array',
        'is_imported' => 'boolean',
    ];

    public function auditSensitiveFields(): array
    {
        return ['medical_certificate_path', 'medical_certificate_name'];
    }

    public function auditEmployeeId(): ?int
    {
        return $this->employee_id;
    }

    public function application()
    {
        return $this->belongsTo(LeaveApplication::class, 'leave_application_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function handoverTo()
    {
        return $this->belongsTo(Employee::class, 'handover_to_employee_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    /** Approved and still away (no return recorded). */
    public function isActive(): bool
    {
        return $this->state === 'approved' && $this->returned_at === null;
    }
}
