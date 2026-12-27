<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** The signature image a user keeps on file for one-tap approval. */
class HrUserSignature extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_user_signatures';

    protected $fillable = ['user_id', 'image_path', 'sha256'];

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
