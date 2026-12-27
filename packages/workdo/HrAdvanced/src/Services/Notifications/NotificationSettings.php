<?php

namespace Workdo\HrAdvanced\Services\Notifications;

use Workdo\HrAdvanced\Models\HrSetting;

/**
 * Per company switches for alert e-mails (stored in hra_settings, key => '1'/'0'). The master switch email_enabled is OFF until HR turns it on;
 * the per kind switches default to ON and only count while the master switch is on. Recipients are never chosen here: they are the same
 * users the in-app alert goes to.
 */
class NotificationSettings
{
    public const MASTER = 'email_enabled';
    /** Master switch of push notifications on phones and browsers (OFF until HR turns it on). The per kind switches below count for e-mail and push alike. */
    public const PUSH_MASTER = 'push_enabled';

    /** kind => settings key */
    public const KINDS = [
        'document_expiry' => 'email_document_expiry',
        'approval_waiting' => 'email_approval_waiting',
        'approval_escalated' => 'email_approval_escalated',
        'leave_due_back' => 'email_leave_due_back',
        'leave_overdue' => 'email_leave_overdue',
        'clearance_overdue' => 'email_clearance_overdue',
        'contract_ending' => 'email_contract_ending',
        'probation_ending' => 'email_probation_ending',
    ];

    public const DEFAULTS = [self::MASTER => '0', self::PUSH_MASTER => '0'] + [
        'email_document_expiry' => '1', 'email_approval_waiting' => '1', 'email_approval_escalated' => '1', 'email_leave_due_back' => '1',
        'email_leave_overdue' => '1', 'email_clearance_overdue' => '1', 'email_contract_ending' => '1', 'email_probation_ending' => '1',
    ];

    public static function keys(): array
    {
        return array_keys(self::DEFAULTS);
    }

    public static function flag(int $companyId, string $key): bool
    {
        return in_array((string) HrSetting::get($companyId, $key, self::DEFAULTS[$key] ?? '0'), ['1', 'true', 'on'], true);
    }

    public static function emailEnabled(int $companyId): bool
    {
        return self::flag($companyId, self::MASTER);
    }

    public static function pushEnabled(int $companyId): bool
    {
        return self::flag($companyId, self::PUSH_MASTER);
    }

    /** True when the push master switch and the switch of this kind are both on. Unknown kinds are never enabled. */
    public static function pushKindEnabled(int $companyId, string $kind): bool
    {
        return isset(self::KINDS[$kind]) && self::pushEnabled($companyId) && self::flag($companyId, self::KINDS[$kind]);
    }

    /** True when the master switch and the switch of this kind are both on. Unknown kinds are never enabled. */
    public static function kindEnabled(int $companyId, string $kind): bool
    {
        return isset(self::KINDS[$kind]) && self::emailEnabled($companyId) && self::flag($companyId, self::KINDS[$kind]);
    }

    /** @return array<string, bool> */
    public static function all(int $companyId): array
    {
        $out = [];
        foreach (self::keys() as $key) {
            $out[$key] = self::flag($companyId, $key);
        }

        return $out;
    }

    /** Saves the given keys (unknown keys are ignored). */
    public static function save(int $companyId, array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                HrSetting::put($companyId, $key, $value ? '1' : '0', true, $userId);
            }
        }
    }
}
