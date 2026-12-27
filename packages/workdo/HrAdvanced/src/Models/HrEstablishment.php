<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrEstablishment extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_establishments';

    protected $fillable = ['name_en', 'name_ar', 'cr_number', 'computer_card_number', 'sponsor_name', 'logo_path', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
