<?php

namespace Workdo\Account\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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

    /** True when a posting or a document points to this cost centre. Nothing can point to one yet; the columns come with the tagging. */
    public function isUsed(): bool
    {
        return false;
    }
}
