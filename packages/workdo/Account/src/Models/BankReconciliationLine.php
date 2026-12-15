<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Model;

/** A ledger line that was seen on the bank statement. */
class BankReconciliationLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['bank_reconciliation_id', 'journal_entry_item_id', 'active_item_id', 'journal_number', 'journal_date', 'amount'];

    protected function casts(): array
    {
        return ['journal_date' => 'date:Y-m-d', 'amount' => 'decimal:2'];
    }
}
