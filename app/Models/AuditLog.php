<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One permanent record of a change to a document. Written only by App\Services\Audit\AuditTrail. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
        'labels' => 'array',
        'is_restricted' => 'boolean',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Salary rows stay hidden unless the caller asks for them after its own permission check.
        static::addGlobalScope('unrestricted', fn (Builder $query) => $query->where('is_restricted', false));

        static::updating(fn () => throw new \LogicException('Audit records cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Audit records cannot be deleted.'));
    }

    public function scopeWithRestricted(Builder $query): Builder
    {
        return $query->withoutGlobalScope('unrestricted');
    }
}
