<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\Account\Models\ChartOfAccount;

/** One budgeted amount: a GL account for one month, optionally for one cost centre. */
class GlBudgetLine extends Model
{
    protected $fillable = ['gl_budget_id', 'account_id', 'month', 'cost_centre_id', 'amount', 'actual_locked_at'];

    protected $casts = ['amount' => 'decimal:2', 'actual_locked_at' => 'datetime'];

    public function budget()
    {
        return $this->belongsTo(GlBudget::class, 'gl_budget_id');
    }

    public function account()
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}
