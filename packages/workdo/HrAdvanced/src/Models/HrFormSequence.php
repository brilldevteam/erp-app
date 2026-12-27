<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Last request number per company, prefix and year. Taken only through FormNumberService (row lock). */
class HrFormSequence extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_form_sequences';

    protected $fillable = ['prefix', 'year', 'last_number'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
