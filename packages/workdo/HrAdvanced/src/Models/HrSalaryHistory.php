<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

class HrSalaryHistory extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_salary_history';

    protected $fillable = [
        'employee_id', 'effective_date', 'basic_salary', 'accommodation_allowance', 'transport_allowance', 'other_allowance',
        'mobile_allowance', 'previous_total', 'new_total', 'increment_amount', 'reason', 'notes',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'basic_salary' => 'decimal:2',
        'accommodation_allowance' => 'decimal:2',
        'transport_allowance' => 'decimal:2',
        'other_allowance' => 'decimal:2',
        'mobile_allowance' => 'decimal:2',
        'previous_total' => 'decimal:2',
        'new_total' => 'decimal:2',
        'increment_amount' => 'decimal:2',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
