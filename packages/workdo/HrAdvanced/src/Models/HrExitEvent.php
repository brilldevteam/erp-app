<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Append-only trail of an exit case. Rows cannot be changed or deleted through Eloquent. */
class HrExitEvent extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'hra_exit_events';

    protected $fillable = ['exit_case_id', 'action', 'actor_user_id', 'note', 'meta', 'ip'];

    protected $casts = ['meta' => 'array', 'created_at' => 'datetime'];

    /** The trail has no creator_id column (actor_user_id says who acted), so this replaces the trait's version. */
    public static function createForCompany(int $companyId, array $attributes, ?int $creatorId = null): static
    {
        $model = new static();
        $model->fill($attributes);
        $model->forceFill(['created_by' => $companyId])->save();

        return $model;
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Exit events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Exit events are immutable.'));
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
