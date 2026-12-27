<?php

namespace Workdo\PettyCashManagement\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Approved spending of a closed month that was corrected: the money went back to the fund of the correction date. */
class PettyCashCorrection extends Model
{
    protected $fillable = ['expense_id', 'pettycash_id', 'amount', 'correction_date', 'reason', 'journal_entry_id', 'user_id', 'created_by'];

    protected function casts(): array
    {
        return ['correction_date' => 'date:Y-m-d', 'amount' => 'decimal:2'];
    }

    public function expense()
    {
        return $this->belongsTo(PettyCashExpense::class, 'expense_id');
    }

    public function pettyCash()
    {
        return $this->belongsTo(PettyCash::class, 'pettycash_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
