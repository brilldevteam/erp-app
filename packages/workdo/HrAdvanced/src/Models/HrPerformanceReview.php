<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

class HrPerformanceReview extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_performance_reviews';

    protected $fillable = ['employee_id', 'review_date', 'period_label', 'score', 'rating', 'reviewer_id', 'comments'];

    protected $casts = ['review_date' => 'date', 'score' => 'decimal:2'];

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
