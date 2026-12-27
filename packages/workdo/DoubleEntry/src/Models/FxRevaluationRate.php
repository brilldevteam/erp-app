<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S3 (PROVISIONAL): a closing rate for one currency on one revaluation date. Preview only. */
class FxRevaluationRate extends Model
{
    protected $fillable = ['rate_date', 'currency_code', 'rate', 'notes', 'creator_id', 'created_by'];

    protected $casts = [
        'rate_date' => 'date:Y-m-d',
        'rate' => 'decimal:8',
    ];
}
