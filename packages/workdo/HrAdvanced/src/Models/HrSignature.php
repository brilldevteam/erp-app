<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/**
 * Signature evidence. Append-only: the only column that may ever change is voided_at (a returned form voids the round's
 * signatures so its sections unlock). Rows are never deleted.
 */
class HrSignature extends Model
{
    use BelongsToCompany;

    protected $table = 'hra_signatures';

    protected $fillable = [
        'form_request_id', 'request_step_id', 'round', 'section', 'signer_user_id', 'signer_name', 'signer_role', 'on_behalf_of_user_id',
        'method', 'image_path', 'image_sha256', 'data_sha256', 'ip', 'user_agent', 'signed_at', 'voided_at',
    ];

    protected $casts = ['signed_at' => 'datetime', 'voided_at' => 'datetime', 'round' => 'integer'];

    protected static function booted(): void
    {
        static::updating(function (self $signature) {
            $changed = array_keys($signature->getDirty());
            if (array_diff($changed, ['voided_at', 'updated_at']) !== []) {
                throw new \LogicException('Signatures are immutable: only voided_at can change.');
            }
            if ($signature->getOriginal('voided_at') !== null) {
                throw new \LogicException('A voided signature cannot change again.');
            }
        });
        static::deleting(fn () => throw new \LogicException('Signatures are immutable and cannot be deleted.'));
    }

    public function scopeActive($q)
    {
        return $q->whereNull($q->getModel()->getTable() . '.voided_at');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
