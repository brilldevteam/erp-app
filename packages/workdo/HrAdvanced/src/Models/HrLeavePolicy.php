<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\Auditable;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\LeaveType;

/**
 * Company policy for one leave kind, optionally narrowed by grade and/or establishment.
 * NULL numeric values mean "HR has not confirmed this yet": the system never invents entitlement, accrual or paid-day numbers.
 */
class HrLeavePolicy extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const KINDS = ['annual', 'business', 'emergency', 'unpaid', 'local', 'sick', 'undertime', 'maternity', 'hajj', 'omrah'];
    public const PAID = ['yes', 'no', 'per_hr'];
    public const ACCRUALS = ['none', 'monthly', 'yearly'];
    public const DAY_BASES = ['calendar', 'working'];
    public const TICKET_MODES = ['none', 'company', 'allowance', 'employee_choice'];

    protected $table = 'hra_leave_policies';

    protected $fillable = [
        'kind', 'leave_type_id', 'grade_id', 'establishment_id', 'is_paid', 'entitlement_days_per_year', 'accrual', 'paid_days',
        'max_days_per_request', 'max_requests_per_year', 'day_basis', 'half_day_allowed', 'requires_attachment', 'requires_reason',
        'once_in_service', 'female_only', 'excess_from_annual', 'counts_holidays_in_delay', 'ticket_mode', 'notes', 'is_active',
    ];

    protected $casts = [
        'entitlement_days_per_year' => 'decimal:2',
        'paid_days' => 'decimal:2',
        'max_days_per_request' => 'decimal:2',
        'max_requests_per_year' => 'integer',
        'half_day_allowed' => 'boolean',
        'requires_attachment' => 'boolean',
        'requires_reason' => 'boolean',
        'once_in_service' => 'boolean',
        'female_only' => 'boolean',
        'excess_from_annual' => 'boolean',
        'counts_holidays_in_delay' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function auditSensitiveFields(): array
    {
        return [];
    }

    public function auditEmployeeId(): ?int
    {
        return null;
    }

    public function leaveType()
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    public function grade()
    {
        return $this->belongsTo(HrMaster::class, 'grade_id');
    }

    public function establishment()
    {
        return $this->belongsTo(HrEstablishment::class, 'establishment_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    /** True while HR has not confirmed the numbers that drive balances (entitlement). */
    public function getValuesUnconfirmedAttribute(): bool
    {
        return $this->entitlement_days_per_year === null;
    }
}
