<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A finance project of one company (Shakir #51). Only income and expense lines carry one; lines without one
 * count as "Not assigned". A closed project stays on the lines that already have it.
 */
class FinanceProject extends Model
{
    public const LINE_TABLES = ['journal_entry_items', 'sales_invoice_items', 'purchase_invoice_items',
        'credit_note_items', 'debit_note_items', 'expenses', 'revenues'];

    protected $fillable = ['code', 'name', 'description', 'status', 'taskly_project_id', 'creator_id', 'created_by'];

    public function scopeForCompany(Builder $query, ?int $companyId = null): Builder
    {
        return $query->where('created_by', $companyId ?? creatorId());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** A used project cannot be deleted; it can only be closed. */
    public function isUsed(): bool
    {
        foreach (self::LINE_TABLES as $table) {
            if (Schema::hasColumn($table, 'project_id') && DB::table($table)->where('project_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
