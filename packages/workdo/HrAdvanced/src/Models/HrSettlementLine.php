<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrSettlementLine extends Model
{
    use BelongsToCompany;

    public const KINDS = ['salary', 'leave', 'eos', 'ticket', 'addition', 'loan', 'charge', 'deduction'];
    /** Kinds HR may add, edit or remove by hand. Calculated kinds (salary, leave, eos, loan) are rebuilt by Recalculate. */
    public const MANUAL_KINDS = ['ticket', 'addition', 'charge', 'deduction'];

    protected $table = 'hra_settlement_lines';

    protected $fillable = ['settlement_id', 'kind', 'label', 'amount', 'direction', 'post_to_payroll', 'is_manual', 'source_type', 'source_id', 'notes', 'sort'];

    protected $casts = ['amount' => 'decimal:2', 'post_to_payroll' => 'boolean', 'is_manual' => 'boolean'];

    public function settlement()
    {
        return $this->belongsTo(HrSettlement::class, 'settlement_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
