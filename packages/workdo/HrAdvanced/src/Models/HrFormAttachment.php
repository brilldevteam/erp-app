<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** A scan or certificate attached to a form (private disk, served only through the attachment route). */
class HrFormAttachment extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_form_attachments';

    protected $fillable = ['form_request_id', 'section', 'path', 'original_name', 'mime', 'size', 'uploaded_by'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
