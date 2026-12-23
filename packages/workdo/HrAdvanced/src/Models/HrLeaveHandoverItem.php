<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrLeaveHandoverItem extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_leave_handover_items';

    protected $fillable = ['leave_application_id', 'label', 'department', 'confirmed_by_user_id', 'confirmed_at', 'notes'];

    protected $casts = ['confirmed_at' => 'datetime'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
