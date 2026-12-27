<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S9 (PROVISIONAL): a repayment the accountant records against a loan. Data only, nothing is posted. */
class FinanceLoanPayment extends Model
{
    protected $fillable = ['loan_id', 'payment_date', 'amount', 'reference', 'journal_id', 'notes', 'creator_id', 'created_by'];

    protected $casts = [
        'payment_date' => 'date:Y-m-d',
        'amount' => 'decimal:2',
    ];

    public function loan()
    {
        return $this->belongsTo(FinanceLoan::class, 'loan_id');
    }
}
