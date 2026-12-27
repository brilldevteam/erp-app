<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;

/**
 * The one leave ledger. Append-only: rows cannot be updated or deleted through Eloquent; a correction is a new row.
 * `days` is signed (credits +, taken -). Closing balance = sum of days. The running balance is computed on read, never stored.
 */
class HrLeaveLedger extends Model
{
    use BelongsToCompany;

    public const ENTRY_TYPES = ['opening', 'accrual', 'taken', 'adjustment', 'reversal'];

    protected $table = 'hra_leave_ledger';

    protected $fillable = [
        'employee_id', 'bucket', 'year', 'entry_type', 'source', 'days', 'effective_date', 'leave_application_id', 'period_key',
        'reason', 'is_imported', 'entered_by',
    ];

    protected $casts = [
        'days' => 'decimal:2',
        'effective_date' => 'date:Y-m-d',
        'year' => 'integer',
        'is_imported' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Leave ledger rows are immutable: add a reversal or adjustment row instead.'));
        static::deleting(fn () => throw new \LogicException('Leave ledger rows are immutable: add a reversal or adjustment row instead.'));
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
