<?php

namespace Workdo\HrAdvanced\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Department;

/** Head of a Hrm department (used by the "department head" approver type). One head per department. */
class HrDepartmentHead extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_department_heads';

    protected $fillable = ['department_id', 'user_id'];

    public function department()
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
