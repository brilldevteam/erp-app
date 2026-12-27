<?php

namespace Workdo\Account\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** A bank statement compared with a cash account in the books. Never deleted: undoing marks it undone. */
class BankReconciliation extends Model
{
    protected $fillable = [
        'gl_account_id', 'start_date', 'statement_date', 'statement_balance', 'book_balance',
        'outstanding_deposits', 'outstanding_withdrawals', 'difference', 'difference_reason', 'notes',
        'status', 'undone_at', 'undone_by', 'creator_id', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'statement_date' => 'date:Y-m-d',
            'statement_balance' => 'decimal:2',
            'book_balance' => 'decimal:2',
            'outstanding_deposits' => 'decimal:2',
            'outstanding_withdrawals' => 'decimal:2',
            'difference' => 'decimal:2',
            'undone_at' => 'datetime',
        ];
    }

    public function glAccount()
    {
        return $this->belongsTo(ChartOfAccount::class, 'gl_account_id');
    }

    public function lines()
    {
        return $this->hasMany(BankReconciliationLine::class);
    }

    public function completedBy()
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    public function undoneBy()
    {
        return $this->belongsTo(User::class, 'undone_by');
    }
}
