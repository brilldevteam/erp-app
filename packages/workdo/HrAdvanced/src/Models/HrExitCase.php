<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\Auditable;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/** One employee leaving the company. See Services/Exit/ExitCaseService for the life cycle. */
class HrExitCase extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const TYPES = ['resignation', 'termination', 'illness', 'contract_end_1y', 'contract_end_2y', 'absconded', 'death'];
    public const OUTCOMES = ['change_employer', 'cancel_and_leave'];
    public const STATUSES = ['draft', 'in_approval', 'clearance', 'settlement', 'closed', 'cancelled'];
    public const OPEN_STATUSES = ['draft', 'in_approval', 'clearance', 'settlement'];
    public const FINAL_STATUSES = ['cancelled', 'transferred'];

    protected $table = 'hra_exit_cases';

    protected $fillable = [
        'employee_id', 'exit_type', 'residence_outcome', 'request_date', 'last_working_day', 'reason', 'destination', 'airport_id', 'status',
        'cancellation_form_request_id', 'clearance_form_request_id', 'resignation_id', 'termination_id', 'clearance_opens_on',
        'absconded_on', 'absconded_reason', 'hr_notes', 'handover_note_text', 'handover_note_path', 'handover_note_name',
        'handover_note_signed_at', 'handover_note_signed_by', 'settlement_waived_reason', 'clearance_override_reason', 'closed_note',
        'closed_at', 'closed_by', 'final_status', 'cancelled_reason',
    ];

    protected $casts = [
        'request_date' => 'date:Y-m-d',
        'last_working_day' => 'date:Y-m-d',
        'clearance_opens_on' => 'date:Y-m-d',
        'absconded_on' => 'date:Y-m-d',
        'handover_note_signed_at' => 'datetime',
        'closed_at' => 'datetime',
        'is_open' => 'boolean',
    ];

    protected static function booted(): void
    {
        // is_open is 1 while the case counts as open and NULL afterwards, so the unique key allows only one open case per employee.
        static::saving(function (self $case) {
            $case->is_open = in_array($case->status, self::OPEN_STATUSES, true) ? true : null;
        });
    }

    public function auditSensitiveFields(): array
    {
        return [];
    }

    public function auditEmployeeId(): ?int
    {
        return $this->employee_id;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function tasks()
    {
        return $this->hasMany(HrExitTask::class, 'exit_case_id');
    }

    public function events()
    {
        return $this->hasMany(HrExitEvent::class, 'exit_case_id');
    }

    public function settlement()
    {
        return $this->hasOne(HrSettlement::class, 'exit_case_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATUSES, true);
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    public function scopeOpen($q)
    {
        return $q->whereIn($q->getModel()->getTable() . '.status', self::OPEN_STATUSES);
    }
}
