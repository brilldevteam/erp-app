<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Database\Eloquent\Model;
use Workdo\HrAdvanced\Services\BelongsToCompany;

/**
 * Company-level HR Advanced settings (key => text value). is_confirmed stays false until HR saves the value, so the UI can
 * warn "placeholder value, not confirmed".
 */
class HrSetting extends Model
{
    use BelongsToCompany;

    public const GM_LEAVE_DAYS = 'approval_gm_leave_days';
    public const GM_LOAN_AMOUNT = 'approval_gm_loan_amount';
    public const ESCALATION_DAYS = 'approval_escalation_working_days';
    public const ESCALATION_USER = 'approval_escalation_user_id';

    /** key => placeholder default */
    public const DEFAULTS = [
        self::GM_LEAVE_DAYS => '30',
        self::GM_LOAN_AMOUNT => '5000',
        self::ESCALATION_DAYS => '2',
        self::ESCALATION_USER => null,
    ];

    protected $table = 'hra_settings';

    protected $fillable = ['key', 'value', 'is_confirmed'];

    protected $casts = ['is_confirmed' => 'boolean'];

    /** The stored value, or $default when the row is missing or empty. */
    public static function get(int $companyId, string $key, mixed $default = null): mixed
    {
        $row = static::forCompany($companyId)->where('key', $key)->first();
        if (!$row || $row->value === null || $row->value === '') {
            return $default;
        }

        return $row->value;
    }

    public static function isConfirmed(int $companyId, string $key): bool
    {
        return (bool) static::forCompany($companyId)->where('key', $key)->value('is_confirmed');
    }

    /** Saves a value (null clears it). Saving through HR marks it confirmed. */
    public static function put(int $companyId, string $key, mixed $value, bool $confirmed = true, ?int $creatorId = null): static
    {
        $stored = $value === null || $value === '' ? null : (string) $value;
        $row = static::forCompany($companyId)->where('key', $key)->first();
        if ($row) {
            $row->forceFill(['value' => $stored, 'is_confirmed' => $confirmed])->save();

            return $row;
        }

        try {
            return static::createForCompany($companyId, ['key' => $key, 'value' => $stored, 'is_confirmed' => $confirmed], $creatorId);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Created at the same moment by another request: update that row instead.
            $row = static::forCompany($companyId)->where('key', $key)->firstOrFail();
            $row->forceFill(['value' => $stored, 'is_confirmed' => $confirmed])->save();

            return $row;
        }
    }

    public function scopeForCompany($q, int $companyId)
    {
        return $q->where($q->getModel()->getTable() . '.created_by', $companyId);
    }
}
