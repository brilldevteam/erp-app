<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** An editable approval chain (e.g. leave, loan). Started requests keep a snapshot of its steps. */
class HrApprovalChain extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_approval_chains';

    protected $fillable = ['code', 'name_en', 'name_ar', 'description', 'is_active', 'is_placeholder'];

    protected $casts = ['is_active' => 'boolean', 'is_placeholder' => 'boolean'];

    public function steps()
    {
        return $this->hasMany(HrApprovalStep::class, 'chain_id')->orderBy('position')->orderBy('id');
    }

    /** True when every role / fixed-user step has its approver set. */
    public function refreshPlaceholderFlag(): void
    {
        $missing = $this->steps()->get()->contains(fn (HrApprovalStep $s) => $s->approverMissing());
        if ($this->is_placeholder !== $missing) {
            $this->forceFill(['is_placeholder' => $missing])->save();
        }
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
