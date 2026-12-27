<?php

namespace Workdo\HrAdvanced\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/** One approval run for one subject (e.g. a form request). A return + resubmit starts a new round of the same record. */
class HrApprovalRequest extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['pending', 'approved', 'rejected', 'returned', 'cancelled'];

    protected $table = 'hra_approval_requests';

    protected $fillable = [
        'chain_id', 'chain_code', 'subject_type', 'subject_id', 'employee_id', 'requester_user_id', 'status', 'round',
        'current_position', 'context', 'submitted_at', 'completed_at',
    ];

    protected $casts = [
        'context' => 'array', 'round' => 'integer', 'current_position' => 'integer', 'subject_id' => 'integer',
        'submitted_at' => 'datetime', 'completed_at' => 'datetime',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function chain()
    {
        return $this->belongsTo(HrApprovalChain::class, 'chain_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requester_user_id');
    }

    public function steps()
    {
        return $this->hasMany(HrApprovalRequestStep::class, 'approval_request_id')->orderBy('round')->orderBy('position')->orderBy('id');
    }

    public function actions()
    {
        return $this->hasMany(HrApprovalAction::class, 'approval_request_id')->orderBy('id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
