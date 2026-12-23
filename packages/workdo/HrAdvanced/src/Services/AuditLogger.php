<?php

namespace Workdo\HrAdvanced\Services;

use Illuminate\Support\Facades\Auth;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrAuditLog;

/** Writes one hra_audit_logs row per changed field: who, when, old, new, ip. Sensitive values are stored masked. */
class AuditLogger
{
    /** Hrm employee fields whose audit values are hidden completely. */
    public const EMPLOYEE_SENSITIVE = ['qid_number', 'basic_salary', 'account_number', 'date_of_birth', 'emergency_contact_number', 'bank_identifier_code', 'bank_branch'];

    /** employee number per company:employee, so a bulk write does not look it up for every field */
    private static array $labels = [];

    /**
     * @param array<string, array{0:mixed,1:mixed}> $changes field => [old, new]
     * @param string[] $sensitiveFields
     */
    public static function record(string $auditableType, int $auditableId, int $companyId, ?int $employeeId, array $changes, array $sensitiveFields = []): void
    {
        $label = null;
        if ($employeeId) {
            $cacheKey = $companyId . ':' . $employeeId;
            $label = self::$labels[$cacheKey] ??= Employee::where('id', $employeeId)->where('created_by', $companyId)->value('employee_id');
        }
        $userId = Auth::id();
        $ip = app()->runningInConsole() && !app()->runningUnitTests() ? null : request()->ip();

        foreach ($changes as $field => [$old, $new]) {
            $sensitive = in_array($field, $sensitiveFields, true);
            HrAuditLog::create([
                'employee_id' => $employeeId,
                'employee_label' => $label,
                'auditable_type' => $auditableType,
                'auditable_id' => $auditableId,
                'field' => $field,
                'old_value' => self::store($old, $sensitive),
                'new_value' => self::store($new, $sensitive),
                'changed_by' => $userId,
                'ip' => $ip,
                'created_by' => $companyId,
            ]);
        }
    }

    private static function store(mixed $value, bool $sensitive): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            $value = $value->format('Y-m-d');
        } elseif (is_array($value)) {
            $value = json_encode($value);
        } elseif (is_bool($value)) {
            $value = $value ? '1' : '0';
        }
        if ($value === null || $value === '') {
            return null;
        }
        // Audit rows hide sensitive values completely (no last digits): the log is readable by more people than the data itself.
        return $sensitive ? '****' : (string) $value;
    }
}
