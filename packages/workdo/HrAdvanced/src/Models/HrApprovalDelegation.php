<?php

namespace Workdo\HrAdvanced\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** user_id hands approvals to delegate_user_id between starts_on and ends_on (inclusive). One hop only. */
class HrApprovalDelegation extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_approval_delegations';

    protected $fillable = ['user_id', 'delegate_user_id', 'starts_on', 'ends_on', 'reason', 'is_active'];

    protected $casts = ['starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d', 'is_active' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function delegate()
    {
        return $this->belongsTo(User::class, 'delegate_user_id');
    }

    public function isCurrent(?\Carbon\Carbon $on = null): bool
    {
        $day = ($on ?? now())->toDateString();

        return $this->is_active && $this->starts_on->toDateString() <= $day && $this->ends_on->toDateString() >= $day;
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
