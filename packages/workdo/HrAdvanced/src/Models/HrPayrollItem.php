<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/**
 * Hand-off row to payroll (unpaid days, delay days, undertime hours, money items). One live row per leave + kind (see is_active).
 * Money kinds created by Services/Money: loan_instalment, settlement_*, ticket_allowance (TicketAllowance via PayrollItemService, source 'leave'),
 * salary_adjustment_pay / salary_adjustment_deduct (SalaryChangeService, source 'salary_history'; no leave, unique per history row + month).
 */
class HrPayrollItem extends Model
{
    use BelongsToCompany;

    public const KINDS = [
        'unpaid_days', 'delay_days', 'undertime_hours', 'loan_instalment', 'settlement_payment', 'settlement_deduction',
        'ticket_allowance', 'salary_adjustment_pay', 'salary_adjustment_deduct',
    ];
    /** Money kinds: amount is set, quantity is 1. Deductions go to payroll loans/deductions, payments to allowances. */
    public const MONEY_DEDUCTIONS = ['loan_instalment', 'settlement_deduction', 'salary_adjustment_deduct'];
    public const MONEY_PAYMENTS = ['settlement_payment', 'ticket_allowance', 'salary_adjustment_pay'];
    public const STATUSES = ['pending', 'posted', 'cancelled'];

    protected $table = 'hra_payroll_items';

    protected $fillable = ['employee_id', 'leave_application_id', 'kind', 'quantity', 'amount', 'label', 'source_type', 'source_id', 'period_date', 'status', 'payroll_id', 'posted_at', 'notes'];

    protected $casts = [
        'quantity' => 'decimal:2',
        'amount' => 'decimal:2',
        'period_date' => 'date:Y-m-d',
        'posted_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        // is_active is 1 while the row counts and NULL once cancelled, so the unique key allows only one live row per leave + kind.
        static::saving(function (self $item) {
            $item->is_active = $item->status === 'cancelled' ? null : true;
        });
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
