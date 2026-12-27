<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Model;

/** One customer statement email: requested, sending, sent, retrying, failed, skipped or unknown (see StatementEmailSender). */
class StatementEmailLog extends Model
{
    protected $fillable = ['created_by', 'customer_id', 'sent_by', 'recipient', 'start_date', 'end_date', 'status', 'request_key', 'attempts', 'last_error', 'sent_at'];

    protected $casts = ['start_date' => 'date', 'end_date' => 'date', 'sent_at' => 'datetime'];

    /** customer_id is the customer's user id, as on invoices and payments. */
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'user_id');
    }
}
