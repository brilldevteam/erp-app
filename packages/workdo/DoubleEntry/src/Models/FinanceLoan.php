<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S9 (PROVISIONAL): a company borrowing and its repayment terms. Preview only. */
class FinanceLoan extends Model
{
    public const FREQUENCIES = ['monthly' => 'Monthly', 'quarterly' => 'Quarterly'];

    public const METHODS = [
        'annuity' => 'Equal instalments (annuity)',
        'equal_principal' => 'Equal principal plus interest',
    ];

    protected $fillable = [
        'number', 'lender', 'reference', 'principal', 'annual_rate', 'start_date', 'first_payment_date', 'instalments', 'frequency',
        'method', 'liability_account_id', 'short_term_account_id', 'interest_account_id', 'bank_account_id', 'drawdown_journal_id', 'status', 'cancel_reason',
        'cancelled_at', 'notes', 'creator_id', 'created_by',
    ];

    protected $casts = [
        'principal' => 'decimal:2',
        'annual_rate' => 'decimal:4',
        'start_date' => 'date:Y-m-d',
        'first_payment_date' => 'date:Y-m-d',
        'instalments' => 'integer',
        'cancelled_at' => 'datetime',
    ];

    public function payments()
    {
        return $this->hasMany(FinanceLoanPayment::class, 'loan_id');
    }
}
