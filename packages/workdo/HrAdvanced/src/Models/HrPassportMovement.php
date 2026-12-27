<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

class HrPassportMovement extends Model
{
    use BelongsToCompany;

    public const HOLDERS = ['employee', 'hr_safe', 'pro', 'embassy', 'sponsor', 'other'];

    protected $table = 'hra_passport_movements';

    protected $fillable = ['employee_id', 'document_id', 'action', 'holder', 'moved_at', 'handled_by', 'reason', 'notes'];

    protected $casts = ['moved_at' => 'datetime'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function document()
    {
        return $this->belongsTo(HrDocument::class, 'document_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    /**
     * Where the passport is now: the latest movement (moved_at, then id) for the employee.
     * The holder column of that row says who has the passport after the movement. Null = never recorded.
     */
    public static function currentFor(int $employeeId, int $companyId): ?self
    {
        return static::forCompany($companyId)
            ->where('employee_id', $employeeId)
            ->orderByDesc('moved_at')
            ->orderByDesc('id')
            ->first();
    }

    /** Holder code of the latest movement, or null when there is no history. */
    public static function currentHolder(int $employeeId, int $companyId): ?string
    {
        return static::currentFor($employeeId, $companyId)?->holder;
    }
}
