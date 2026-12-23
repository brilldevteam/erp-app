<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/** Append-only log of who viewed, printed, downloaded, signed or decided a form. */
class HrFormEvent extends Model
{
    use BelongsToCompany;

    public const ACTIONS = ['view', 'create', 'edit', 'submit', 'sign', 'approve', 'reject', 'return', 'cancel', 'print', 'blank_print', 'download', 'bulk_download', 'attach', 'integrity_failed'];

    protected $table = 'hra_form_events';

    protected $fillable = ['form_request_id', 'action', 'user_id', 'ip', 'user_agent', 'meta'];

    protected $casts = ['meta' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Form events are immutable.'));
        static::deleting(fn () => throw new \LogicException('Form events are immutable.'));
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
