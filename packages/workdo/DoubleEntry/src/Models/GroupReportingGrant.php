<?php

namespace Workdo\DoubleEntry\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Shakir Step 5 stage S10 (PROVISIONAL): one company (created_by) allows another company (grantee_company_id)
 * to include its figures in a read-only group report. Active while revoked_at is empty.
 */
class GroupReportingGrant extends Model
{
    protected $fillable = ['grantee_company_id', 'notes', 'revoked_at', 'creator_id', 'created_by'];

    protected $casts = ['revoked_at' => 'datetime'];

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at');
    }
}
