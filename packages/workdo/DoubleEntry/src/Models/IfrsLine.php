<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Shakir Step 5 stage S1 (PROVISIONAL): one line of a company's own statement layout. */
class IfrsLine extends Model
{
    public const STATEMENTS = ['sfp' => 'Statement of financial position', 'pl' => 'Statement of profit or loss'];
    public const PRESENTATIONS = ['debit' => 'Debit balance shows as positive', 'credit' => 'Credit balance shows as positive'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(IfrsAccountMapping::class, 'ifrs_line_id');
    }
}
