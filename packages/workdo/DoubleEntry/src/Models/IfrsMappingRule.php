<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Finance phase 2 D4d (PROVISIONAL): a default rule mapping accounts by category and/or code prefix to a statement line. */
class IfrsMappingRule extends Model
{
    public const CATEGORIES = ['assets' => 'Assets', 'liabilities' => 'Liabilities', 'equity' => 'Equity', 'revenue' => 'Revenue', 'expenses' => 'Expenses'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['priority' => 'integer', 'ifrs_line_id' => 'integer'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(IfrsLine::class, 'ifrs_line_id');
    }
}
