<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/** Shakir Step 5 stage S9 (PROVISIONAL): one posted bill line or journal line counted as a CWIP project's cost. */
class CwipCost extends Model
{
    public const SOURCES = ['purchase_invoice' => 'Bill line', 'journal_entry' => 'Journal line'];

    protected $fillable = ['project_id', 'source_type', 'source_id', 'source_line_id', 'source_amount', 'notes', 'creator_id', 'created_by'];

    protected $casts = ['source_amount' => 'decimal:2'];

    public function project()
    {
        return $this->belongsTo(CwipProject::class, 'project_id');
    }
}
