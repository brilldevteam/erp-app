<?php

namespace App\Services\Audit;

use App\Models\Setting;
use Closure;

/**
 * The settings in the audit trail: those that decide how money is booked or what stands on an invoice.
 * Every other setting is ignored, because many hold passwords and keys (see SensitiveSettingAuditService).
 */
class AuditSettings
{
    public const KEYS = [
        'company_name', 'registration_number', 'tax_number', 'tax_type', 'vat_gst_number_switch',
        'defaultCurrency', 'currencyName', 'currencySymbol',
        'pettyCashAccountId', 'exchangeGainAccountId', 'exchangeLossAccountId',
        'journal_approval_enabled',
    ];

    public static function listed(string $key): bool
    {
        return in_array($key, self::KEYS, true);
    }

    /** Run $write, which saves one setting and returns it, and record the change when the key is listed. */
    public static function save(string $key, int $companyId, Closure $write): void
    {
        if (!self::listed($key)) {
            $write();

            return;
        }

        $audit = app(AuditTrail::class);
        $setting = Setting::where('key', $key)->where('created_by', $companyId)->first();
        $setting ? $audit->record($setting, 'changed', $write) : $audit->created($write);
    }
}
