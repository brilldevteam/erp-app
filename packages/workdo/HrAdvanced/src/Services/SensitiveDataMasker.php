<?php

namespace Workdo\HrAdvanced\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;

/** Masks QID, passport number, IBAN and salary fields for users without view-hra-sensitive-data. */
class SensitiveDataMasker
{
    public const PERMISSION = 'view-hra-sensitive-data';

    /** Field names that are always treated as sensitive when masking arrays. */
    public const SENSITIVE_FIELDS = [
        'qid_number', 'passport_number', 'iban', 'account_number',
        'basic_salary', 'contract_salary', 'old_salary', 'increment_amount', 'total_salary',
        'accommodation_allowance', 'transport_allowance', 'other_allowance', 'mobile_allowance',
        'previous_total', 'new_total',
    ];

    public static function canView(?User $user = null): bool
    {
        $user = $user ?? Auth::user();
        return $user !== null && $user->can(self::PERMISSION);
    }

    /** Always masks: keeps the last 4 characters of long values, hides short values and numbers completely. */
    public static function mask(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $text = (string) $value;
        if (mb_strlen($text) <= 8) {
            return '****';
        }
        return '****' . mb_substr($text, -4);
    }

    /** Value as the given user may see it. */
    public static function value(mixed $value, ?User $user = null): mixed
    {
        return self::canView($user) ? $value : self::mask($value);
    }

    /** Masks the listed (or default sensitive) keys of an array when the user lacks the permission. */
    public static function maskArray(array $data, ?array $fields = null, ?User $user = null): array
    {
        if (self::canView($user)) {
            return $data;
        }
        foreach ($fields ?? self::SENSITIVE_FIELDS as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = self::mask($data[$field]);
            }
        }
        return $data;
    }

    /** True when the HR form's request is a sick leave (its approver comments may carry medical detail). */
    public static function isSickForm(int $companyId, ?array $formData): bool
    {
        return ($formData['request']['kind'] ?? null) === 'sick';
    }

    /** Replaces every approver comment of an approval timeline with "Hidden" (sick forms, viewers without the permission). */
    public static function hideTimelineComments(array $timeline): array
    {
        foreach ($timeline['rounds'] ?? [] as $r => $round) {
            foreach ($round['steps'] ?? [] as $k => $step) {
                if (!empty($step['comment'])) {
                    $timeline['rounds'][$r]['steps'][$k]['comment'] = __('Hidden');
                }
            }
        }
        foreach ($timeline['actions'] ?? [] as $k => $action) {
            if (!empty($action['comment'])) {
                $timeline['actions'][$k]['comment'] = __('Hidden');
            }
        }

        return $timeline;
    }
}
