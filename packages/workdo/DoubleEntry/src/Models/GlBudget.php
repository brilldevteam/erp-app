<?php

namespace Workdo\DoubleEntry\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * A GL budget or forecast version (Finance phase 2, Planning B1). Lines are GL account x month, optionally per
 * cost centre. Actuals are never stored here; they are read from posted journal lines.
 */
class GlBudget extends Model
{
    public const KINDS = ['budget', 'forecast'];
    public const STATUSES = ['draft', 'approved', 'archived'];

    protected $fillable = ['created_by', 'name', 'kind', 'source_budget_id', 'fiscal_year_start', 'status',
        'approved_by', 'approved_at', 'last_edited_by', 'creator_id'];

    protected $casts = ['fiscal_year_start' => 'date', 'approved_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(GlBudgetLine::class);
    }

    public function source()
    {
        return $this->belongsTo(self::class, 'source_budget_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** The 12 months of the budget year, as YYYY-MM. */
    public function months(): array
    {
        $start = $this->fiscal_year_start->copy()->startOfMonth();

        return array_map(fn ($i) => $start->copy()->addMonthsNoOverflow($i)->format('Y-m'), range(0, 11));
    }
}
