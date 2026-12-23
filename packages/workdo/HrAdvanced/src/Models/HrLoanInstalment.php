<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/**
 * One scheduled deduction of a loan. Status: scheduled (no payroll item yet) | posted (a pending payroll item exists) | paid (payroll used it)
 * | skipped | written_off | settled | cancelled. A paid instalment is never changed.
 */
class HrLoanInstalment extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['scheduled', 'posted', 'paid', 'skipped', 'written_off', 'settled', 'cancelled'];
    /** Not paid yet and still to be collected. */
    public const UNPAID = ['scheduled', 'posted'];
    /** Statuses that reduce the loan balance. */
    public const REDUCES_BALANCE = ['paid', 'written_off', 'settled'];

    protected $table = 'hra_loan_instalments';

    protected $fillable = ['loan_id', 'sequence', 'due_month', 'amount', 'kind', 'status', 'payroll_item_id', 'paid_at', 'skip_reason'];

    protected $casts = [
        'sequence' => 'integer',
        'due_month' => 'date:Y-m-d',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function loan()
    {
        return $this->belongsTo(HrLoan::class, 'loan_id');
    }

    public function payrollItem()
    {
        return $this->belongsTo(HrPayrollItem::class, 'payroll_item_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
