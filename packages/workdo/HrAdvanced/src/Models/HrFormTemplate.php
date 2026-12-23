<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** One of the company's HR forms (joining, annual leave, ...). The layout and labels live in its versions. */
class HrFormTemplate extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_form_templates';

    protected $fillable = ['code', 'name_en', 'name_ar', 'number_prefix', 'chain_code', 'current_version_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        // Forms filed under a template keep it (the database cascades only for a company delete). Switch it off instead.
        static::deleting(function (self $template) {
            if (HrFormRequest::where('template_id', $template->id)->exists()) {
                throw new \LogicException('A form template with forms on file cannot be deleted: switch it off instead.');
            }
        });
    }

    public function versions()
    {
        return $this->hasMany(HrFormTemplateVersion::class, 'template_id');
    }

    public function currentVersion()
    {
        return $this->belongsTo(HrFormTemplateVersion::class, 'current_version_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
