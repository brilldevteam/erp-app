<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A cost centre of one company (a branch, a department, a project). Only income and expense lines carry one;
 * lines without one count as "Not assigned" in the reports.
 */
class CostCentre extends Model
{
    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
        'creator_id',
        'created_by',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function scopeForCompany(Builder $query, ?int $companyId = null): Builder
    {
        return $query->where('created_by', $companyId ?? creatorId());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** A used centre remains available to historic documents, even after deactivation. */
    public function isUsed(): bool
    {
        foreach (['journal_entry_items', 'sales_invoices', 'purchase_invoices', 'purchase_invoice_items',
            'credit_notes', 'debit_notes', 'expenses', 'revenues'] as $table) {
            if (DB::table($table)->where('cost_centre_id', $this->id)->exists()) {
                return true;
            }
        }

        return false;
    }
}
