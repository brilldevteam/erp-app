<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Append-only history of a loan: who changed what, why, from which address. Rows cannot be updated or deleted. */
class HrLoanEvent extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;

    public const ACTIONS = [
        'created', 'skip', 'reschedule', 'early_settle', 'write_off', 'moved_to_settlement', 'restored', 'settlement_closed',
        'payroll_posted', 'payroll_reversed', 'cancelled', 'import',
    ];

    protected $table = 'hra_loan_events';

    protected $fillable = ['loan_id', 'instalment_id', 'action', 'amount', 'reason', 'actor_user_id', 'ip'];

    protected $casts = ['amount' => 'decimal:2', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Loan events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Loan events are immutable.'));
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
