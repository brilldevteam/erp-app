<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/**
 * An approved loan. Money is decimal(12,2). `balance` is a cached remaining figure kept by LoanService::recomputeBalance
 * (approved - paid - written off - settled instalments): never set it anywhere else.
 */
class HrLoan extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['active', 'closed', 'written_off', 'settled_early', 'moved_to_settlement', 'cancelled'];

    protected $table = 'hra_loans';

    protected $fillable = [
        'employee_id', 'form_request_id', 'reason', 'requested_amount', 'approved_amount', 'monthly_instalment', 'instalment_count', 'start_month',
        'approved_on', 'consent_at', 'status', 'balance', 'is_imported', 'closed_at', 'settlement_id', 'notes', 'approver_notes',
    ];

    protected $casts = [
        'requested_amount' => 'decimal:2',
        'approved_amount' => 'decimal:2',
        'monthly_instalment' => 'decimal:2',
        'balance' => 'decimal:2',
        'instalment_count' => 'integer',
        'start_month' => 'date:Y-m-d',
        'approved_on' => 'date:Y-m-d',
        'consent_at' => 'datetime',
        'closed_at' => 'datetime',
        'is_imported' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function formRequest()
    {
        return $this->belongsTo(HrFormRequest::class, 'form_request_id');
    }

    public function instalments()
    {
        return $this->hasMany(HrLoanInstalment::class, 'loan_id')->orderBy('due_month')->orderBy('sequence');
    }

    public function events()
    {
        return $this->hasMany(HrLoanEvent::class, 'loan_id')->orderBy('id');
    }

    /** True while the loan still collects money through payroll: active, or an early settlement that is not paid yet. */
    public function isOpen(): bool
    {
        return $this->status === 'active' || ($this->status === 'settled_early' && (float) $this->balance > 0);
    }

    /** Loans that still collect through payroll. */
    public function scopeOpen($q)
    {
        $table = $q->getModel()->getTable();

        return $q->where(function ($w) use ($table) {
            $w->where($table . '.status', 'active')->orWhere(fn ($x) => $x->where($table . '.status', 'settled_early')->where($table . '.balance', '>', 0));
        });
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
