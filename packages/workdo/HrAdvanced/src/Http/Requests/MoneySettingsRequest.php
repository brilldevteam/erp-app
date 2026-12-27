<?php

namespace Workdo\HrAdvanced\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * Money settings (loans, end of service, settlement, exit, payroll hours). Any subset of the keys may be sent; a nullable setting
 * sent blank means "no limit". Ranges are sanity bounds only, the real values are HR's.
 */
class MoneySettingsRequest extends FormRequest
{
    /** key => [type number|integer|flag|select, min, max, nullable] (also read by MoneySettingsController::meta) */
    public const RULES = [
        'loan_max_amount' => ['number', 0, 1000000000, true],
        'loan_max_basic_multiple' => ['number', 0, 1000, true],
        'loan_max_eos_share_percent' => ['number', 0, 100, true],
        'loan_max_instalments' => ['integer', 1, 600, false],
        'loan_one_open_at_a_time' => ['flag', null, null, false],
        'loan_min_service_months' => ['integer', 0, 600, false],
        'eos_days_per_year' => ['number', 0, 366, false],
        'eos_month_days' => ['number', 1, 31, false],
        'eos_year_days' => ['number', 360, 366, false],
        'eos_min_service_days' => ['integer', 0, 3650, false],
        'leave_payout_enabled' => ['flag', null, null, false],
        'leave_payout_month_days' => ['number', 1, 31, false],
        'clearance_open_days_before' => ['integer', 0, 365, false],
        'clearance_sla_days' => ['integer', 0, 60, false],
        'probation_months' => ['integer', 1, 24, true],
        'probation_alert_days' => ['integer', 1, 180, false],
        'payroll_hours_per_day' => ['number', 1, 24, false],
        'ticket_pay_timing' => ['select', null, null, false],
    ];

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $rules = [];
        foreach (self::RULES as $key => [$type, $min, $max, $nullable]) {
            $rule = ['sometimes', $nullable ? 'nullable' : 'required'];
            if ($type === 'flag') {
                $rule[] = 'boolean';
            } elseif ($type === 'select') {
                $rule[] = Rule::in(MoneySettings::SELECTS[$key]);
            } else {
                $rule[] = $type === 'integer' ? 'integer' : 'numeric';
                $rule[] = 'min:' . $min;
                $rule[] = 'max:' . $max;
            }
            $rules[$key] = $rule;
        }

        return $rules;
    }
}
