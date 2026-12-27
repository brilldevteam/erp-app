<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

class HrDocumentType extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_document_types';

    // created_by / creator_id are set by the seeder or controller, never from a request.
    protected $fillable = ['code', 'name_en', 'name_ar', 'requires_number', 'is_core', 'alert_days', 'is_active'];

    protected $casts = [
        'requires_number' => 'boolean',
        'is_core' => 'boolean',
        'is_active' => 'boolean',
        'alert_days' => 'array',
    ];

    public function documents()
    {
        return $this->hasMany(HrDocument::class, 'document_type_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
