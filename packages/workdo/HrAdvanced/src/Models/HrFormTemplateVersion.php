<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/**
 * One revision of a form layout. A published revision is immutable: signed forms keep the revision they were created under.
 * Editing means a new draft revision, which is published to become the template's current version.
 */
class HrFormTemplateVersion extends Model
{
    use BelongsToCompany;

    public const STATUSES = ['draft', 'published'];

    protected $table = 'hra_form_template_versions';

    protected $fillable = [
        'template_id', 'revision', 'format_no', 'issue_date', 'revision_date', 'format_is_placeholder', 'schema',
        'conditions_en', 'conditions_ar', 'distribution', 'status', 'published_at', 'published_by',
    ];

    protected $casts = [
        'issue_date' => 'date:Y-m-d',
        'revision_date' => 'date:Y-m-d',
        'format_is_placeholder' => 'boolean',
        'schema' => 'array',
        'distribution' => 'array',
        'published_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // A published revision never changes (the draft -> published switch itself starts from a draft).
        static::updating(function (self $version) {
            if ($version->getOriginal('status') === 'published') {
                throw new \LogicException('A published form revision is immutable: create a new revision instead.');
            }
        });
        static::deleting(function (self $version) {
            if ($version->status === 'published') {
                throw new \LogicException('A published form revision cannot be deleted.');
            }
        });
    }

    public function template()
    {
        return $this->belongsTo(HrFormTemplate::class, 'template_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
