<?php

namespace Workdo\HrAdvanced\Services;

/**
 * Add to a model to log field changes. The model supplies:
 *  - auditSensitiveFields(): string[]  fields stored masked
 *  - auditEmployeeId(): ?int
 * Rows without created_by (no company) are skipped: there is no tenant to log against.
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function ($model) {
            $changes = [];
            foreach ($model->getAttributes() as $field => $value) {
                if (in_array($field, ['id', 'created_at', 'updated_at', 'created_by', 'creator_id'], true) || $value === null || $value === '') {
                    continue;
                }
                $changes[$field] = [null, $model->getAttribute($field)];
            }
            $model->writeAudit($changes);
        });

        static::updated(function ($model) {
            $changes = [];
            foreach ($model->getChanges() as $field => $new) {
                if ($field === 'updated_at') {
                    continue;
                }
                $changes[$field] = [$model->getOriginal($field), $model->getAttribute($field)];
            }
            $model->writeAudit($changes);
        });

        static::deleted(function ($model) {
            $model->writeAudit(['_deleted' => [null, '1']]);
        });
    }

    protected function writeAudit(array $changes): void
    {
        if (!$changes || !$this->created_by) {
            return;
        }
        AuditLogger::record(static::class, (int) $this->getKey(), (int) $this->created_by, $this->auditEmployeeId(), $changes, $this->auditSensitiveFields());
    }
}
