<?php

namespace App\Models;

use App\Services\Audit\AuditTrail;
use Illuminate\Database\Eloquent\Model;

class ZohoMigrationEvent extends Model
{
    protected $fillable = ['batch_id', 'tenant_id', 'user_id', 'stage_key', 'event_type', 'message', 'metadata'];

    /** The events of a run that wrote company records. Each gets one audit record, saved or undone with the run. */
    private const AUDITED = ['stage_imported', 'manual_prerequisite_imported', 'petty_cash_refreshed'];

    protected static function booted(): void
    {
        static::created(function (self $event) {
            if (!in_array($event->event_type, self::AUDITED, true)) {
                return;
            }
            $audit = app(AuditTrail::class);
            $audit->withSource('import', fn () => $audit->summary(
                'zoho_import',
                (int) $event->tenant_id,
                (int) $event->batch_id,
                ZohoMigrationBatch::whereKey($event->batch_id)->value('name'),
                'imported',
                ['step' => $event->stage_key, 'message' => $event->message, 'result' => $event->metadata],
                User::find($event->user_id)
            ));
        });
    }

    protected function casts(): array
    {
        return ['metadata' => 'array'];
    }
}
