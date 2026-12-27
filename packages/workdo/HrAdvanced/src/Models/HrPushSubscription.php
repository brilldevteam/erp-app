<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** A device (browser or phone) a user switched push notifications on for. The endpoint is a secret URL and is stored encrypted. */
class HrPushSubscription extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_push_subscriptions';

    protected $fillable = ['user_id', 'endpoint_hash', 'endpoint', 'p256dh', 'auth', 'user_agent', 'failures', 'last_success_at'];

    protected $casts = ['endpoint' => 'encrypted', 'p256dh' => 'encrypted', 'auth' => 'encrypted', 'last_success_at' => 'datetime'];

    protected $hidden = ['endpoint', 'p256dh', 'auth'];

    public static function hashOf(string $endpoint): string
    {
        return hash('sha256', $endpoint);
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
