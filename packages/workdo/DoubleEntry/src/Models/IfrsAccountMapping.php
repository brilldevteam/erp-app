<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Workdo\Account\Models\ChartOfAccount;

/** Shakir Step 5 stage S1 (PROVISIONAL): an account linked by hand to one statement line. */
class IfrsAccountMapping extends Model
{
    protected $guarded = [];

    public function line(): BelongsTo
    {
        return $this->belongsTo(IfrsLine::class, 'ifrs_line_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}
