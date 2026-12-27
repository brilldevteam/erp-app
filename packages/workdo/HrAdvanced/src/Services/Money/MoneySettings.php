<?php

namespace Workdo\HrAdvanced\Services\Money;

use Workdo\HrAdvanced\Models\HrSetting;

/**
 * Release 4 company settings (loans, end of service, settlement, exit, payroll hours). Stored in hra_settings (key => text).
 * EVERY value is a PLACEHOLDER until HR saves the settings page (HrSetting::isConfirmed). Nothing here is hard-coded in a rule:
 * services always read through get()/number().
 *
 * null as a default means "no limit / not set".
 */
class MoneySettings
{
    public const DEFAULTS = [
        // loans
        'loan_max_amount' => null,              // absolute cap, null = no cap
        'loan_max_basic_multiple' => null,      // cap as a multiple of basic salary, null = no cap
        'loan_max_eos_share_percent' => null,   // cap as % of the end-of-service estimate, null = no cap
        'loan_max_instalments' => '24',
        'loan_one_open_at_a_time' => '1',
        'loan_min_service_months' => '6',
        // end of service (default rule: basic / month_days x days_per_year x years)
        'eos_days_per_year' => '21',
        'eos_month_days' => '30',
        'eos_year_days' => '365',
        'eos_min_service_days' => '365',        // below this nothing is due (legal minimum, placeholder)
        // settlement
        'leave_payout_enabled' => '1',
        'leave_payout_month_days' => '30',      // unused leave day = basic / this
        // exit
        'clearance_open_days_before' => '7',
        'clearance_sla_days' => '3',
        // probation: months from the joining date (null = not set: only employees with their own probation end date are alerted), days of warning
        'probation_months' => null,
        'probation_alert_days' => '30',
        // payroll hook
        'payroll_hours_per_day' => '8',
        // when an annual-leave ticket allowance is paid: next_salary = first payroll month after the leave starts, advance = at once
        'ticket_pay_timing' => 'next_salary',
    ];

    /** keys that hold one of a fixed list of words */
    public const SELECTS = ['ticket_pay_timing' => ['next_salary', 'advance']];

    /** keys that are whole/decimal numbers (others are 0/1 flags) */
    public const FLAGS = ['loan_one_open_at_a_time', 'leave_payout_enabled'];

    public static function get(int $companyId, string $key): ?string
    {
        $value = HrSetting::get($companyId, $key, self::DEFAULTS[$key] ?? null);

        return $value === null ? null : (string) $value;
    }

    /** Numeric value or null (not set). */
    public static function number(int $companyId, string $key): ?float
    {
        $value = self::get($companyId, $key);

        return $value === null || $value === '' || !is_numeric($value) ? null : (float) $value;
    }

    public static function flag(int $companyId, string $key): bool
    {
        return in_array(self::get($companyId, $key), ['1', 'true', 'on'], true);
    }

    /** Ticket allowance timing: always one of SELECTS['ticket_pay_timing'] (anything else counts as next_salary). */
    public static function ticketPayTiming(int $companyId): string
    {
        $value = self::get($companyId, 'ticket_pay_timing');

        return in_array($value, self::SELECTS['ticket_pay_timing'], true) ? $value : 'next_salary';
    }

    /** Working hours in a day for undertime (payroll hook). Never zero or absurd. */
    public static function hoursPerDay(int $companyId): float
    {
        $hours = self::number($companyId, 'payroll_hours_per_day') ?? 8.0;

        return $hours >= 1 && $hours <= 24 ? $hours : 8.0;
    }

    /** @return array<string, array{value: ?string, is_confirmed: bool}> */
    public static function all(int $companyId): array
    {
        $out = [];
        foreach (array_keys(self::DEFAULTS) as $key) {
            $out[$key] = ['value' => self::get($companyId, $key), 'is_confirmed' => HrSetting::isConfirmed($companyId, $key)];
        }

        return $out;
    }

    /** Saves the given keys (unknown keys are ignored). A blank value of a nullable setting clears it. */
    public static function save(int $companyId, array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            if (!array_key_exists($key, self::DEFAULTS)) {
                continue;
            }
            if (in_array($key, self::FLAGS, true)) {
                $value = $value ? '1' : '0';
            }
            HrSetting::put($companyId, $key, $value, true, $userId);
        }
    }
}
