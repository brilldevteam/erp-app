<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S2 (PROVISIONAL): one source line spread over months. Preview only. */
class PeriodSchedule extends Model
{
    public const TYPES = [
        'accrual' => 'Accrued expense',
        'prepayment' => 'Prepayment',
        'deferred_revenue' => 'Deferred revenue',
    ];

    /** Type => the source document it takes its line from. */
    public const SOURCES = [
        'accrual' => 'purchase_order',
        'prepayment' => 'purchase_invoice',
        'deferred_revenue' => 'sales_invoice',
    ];

    public const METHODS = [
        'daily' => 'By days in each month',
        'equal_months' => 'Equal amount each month',
    ];

    protected $fillable = [
        'number', 'type', 'source_type', 'source_id', 'source_line_id', 'source_amount', 'amount', 'start_date', 'end_date',
        'method', 'balance_account_id', 'pl_account_id', 'status', 'cancel_reason', 'cancelled_at', 'notes', 'creator_id', 'created_by',
        'activated_at', 'activated_by', 'settled_at',
    ];

    protected $casts = [
        'source_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'start_date' => 'date:Y-m-d',
        'end_date' => 'date:Y-m-d',
        'cancelled_at' => 'datetime',
        'activated_at' => 'datetime',
        'settled_at' => 'datetime',
    ];
}
