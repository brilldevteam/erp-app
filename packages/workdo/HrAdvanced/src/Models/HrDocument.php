<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Services\Auditable;

class HrDocument extends Model
{
    use Auditable;
    use BelongsToCompany;

    public const VALID = 'valid';
    public const EXPIRING_90 = 'expiring_90';
    public const EXPIRING_60 = 'expiring_60';
    public const EXPIRING_30 = 'expiring_30';
    public const EXPIRED = 'expired';

    protected $table = 'hra_documents';

    protected $fillable = [
        'employee_id', 'document_type_id', 'number', 'issue_date', 'expiry_date', 'file_path', 'original_name',
        'version', 'is_current', 'supersedes_id', 'meta', 'notes',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'expiry_date' => 'date',
        'is_current' => 'boolean',
        'version' => 'integer',
        'meta' => 'array',
    ];

    public function auditSensitiveFields(): array
    {
        return ['number'];
    }

    public function auditEmployeeId(): ?int
    {
        return $this->employee_id;
    }

    public function employee()
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function type()
    {
        return $this->belongsTo(HrDocumentType::class, 'document_type_id');
    }

    public function supersedes()
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }

    public function scopeCurrent($q)
    {
        return $q->where($q->getModel()->getTable() . '.is_current', true);
    }

    /** Whole days from today to expiry: negative once expired, null when the document has no expiry. */
    public function getDaysToExpiryAttribute(): ?int
    {
        if (!$this->expiry_date) {
            return null;
        }
        return (int) now()->startOfDay()->diffInDays($this->expiry_date->copy()->startOfDay(), false);
    }

    /** valid | expiring_90 | expiring_60 | expiring_30 | expired. Day 0 (expires today) counts as expiring_30, past is expired. */
    public function getStatusAttribute(): string
    {
        return self::statusForDays($this->days_to_expiry);
    }

    public static function statusForDays(?int $days): string
    {
        if ($days === null) {
            return self::VALID;
        }
        if ($days < 0) {
            return self::EXPIRED;
        }
        if ($days <= 30) {
            return self::EXPIRING_30;
        }
        if ($days <= 60) {
            return self::EXPIRING_60;
        }
        if ($days <= 90) {
            return self::EXPIRING_90;
        }
        return self::VALID;
    }
}
