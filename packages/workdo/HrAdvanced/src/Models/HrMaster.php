<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrMaster extends Model
{
    use BelongsToCompany;

    public const TYPES = ['work_location', 'job_title', 'id_profession', 'grade', 'nationality', 'airport'];

    protected $table = 'hra_masters';

    protected $fillable = ['type', 'name_en', 'name_ar', 'code', 'establishment_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function establishment()
    {
        return $this->belongsTo(HrEstablishment::class, 'establishment_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    public function scopeOfType($q, string $type)
    {
        return $q->where($q->getModel()->getTable() . '.type', $type);
    }
}
