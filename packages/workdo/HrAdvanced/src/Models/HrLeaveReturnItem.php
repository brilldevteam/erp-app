<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrLeaveReturnItem extends Model
{
    use BelongsToCompany;

    public const ITEMS = ['equipment', 'keys', 'laptop', 'sim', 'passport', 'vehicle', 'accommodation_keys', 'other'];
    public const STATUSES = ['returned', 'not_applicable', 'outstanding'];

    protected $table = 'hra_leave_return_items';

    protected $fillable = ['leave_application_id', 'item', 'status', 'confirmed_by', 'confirmed_at', 'notes'];

    protected $casts = ['confirmed_at' => 'datetime'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
