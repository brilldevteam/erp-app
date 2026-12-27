<?php

namespace Workdo\DoubleEntry\Models;

use App\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;

/** Finance phase 2 D2b (PROVISIONAL): one bad-debt write-off of a sales invoice. */
class InvoiceWriteOff extends Model
{
    protected $fillable = [
        'company_id', 'sales_invoice_id', 'write_off_date', 'amount', 'base_amount', 'reason', 'journal_id', 'status',
        'cancel_journal_id', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'request_token', 'creator_id', 'created_by',
    ];

    protected $casts = [
        'write_off_date' => 'date',
        'amount' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'cancelled_at' => 'datetime',
    ];

    public function invoice()
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }
}
