<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\Auditable;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/** Final settlement of an exit case. Totals are always recomputed from the lines on the server (SettlementService). */
class HrSettlement extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const STATUSES = ['draft', 'calculated', 'in_approval', 'approved', 'posted', 'void'];
    /** Lines and the EOS override can change only in these states. */
    public const EDITABLE = ['draft', 'calculated'];
    public const SUBJECT = 'settlement';

    protected $table = 'hra_settlements';

    protected $fillable = [
        'exit_case_id', 'employee_id', 'status', 'as_of_date', 'basic_salary', 'years_of_service', 'unpaid_days', 'salary_amount',
        'leave_balance_days', 'leave_amount', 'eos_amount', 'eos_override_amount', 'eos_override_reason', 'eos_override_by', 'ticket_amount',
        'additions_total', 'loan_balance', 'charges_total', 'deductions_total', 'net_amount', 'calc_snapshot', 'approval_request_id',
        'final_pdf_path', 'calculated_at', 'submitted_at', 'approved_at', 'posted_at', 'posted_by',
    ];

    protected $casts = [
        'as_of_date' => 'date:Y-m-d',
        'basic_salary' => 'decimal:2', 'years_of_service' => 'decimal:2', 'unpaid_days' => 'decimal:2', 'salary_amount' => 'decimal:2',
        'leave_balance_days' => 'decimal:2', 'leave_amount' => 'decimal:2', 'eos_amount' => 'decimal:2', 'eos_override_amount' => 'decimal:2',
        'ticket_amount' => 'decimal:2', 'additions_total' => 'decimal:2', 'loan_balance' => 'decimal:2', 'charges_total' => 'decimal:2',
        'deductions_total' => 'decimal:2', 'net_amount' => 'decimal:2',
        'calc_snapshot' => 'array',
        'calculated_at' => 'datetime', 'submitted_at' => 'datetime', 'approved_at' => 'datetime', 'posted_at' => 'datetime',
    ];

    public function auditSensitiveFields(): array
    {
        return ['basic_salary', 'salary_amount', 'leave_amount', 'eos_amount', 'eos_override_amount', 'ticket_amount', 'additions_total',
            'loan_balance', 'charges_total', 'deductions_total', 'net_amount', 'calc_snapshot'];
    }

    public function auditEmployeeId(): ?int
    {
        return $this->employee_id;
    }

    public function exitCase()
    {
        return $this->belongsTo(HrExitCase::class, 'exit_case_id');
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function lines()
    {
        return $this->hasMany(HrSettlementLine::class, 'settlement_id')->orderBy('sort')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, self::EDITABLE, true);
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
