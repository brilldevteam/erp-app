<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Http\Requests\MoneySettingsRequest;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * Release 4 company settings: loan limits, end-of-service numbers, settlement, exit and payroll hours. Every value is a PLACEHOLDER until HR
 * saves the page (is_confirmed false -> show "not confirmed"). Nothing is hard-coded in a rule: every service reads these. All routes need
 * manage-hra-money-settings.
 *
 * Setting S = {value: string|null, is_confirmed: bool, default: string|null}. A null value on a nullable setting means "no limit / not set".
 * Groups and ranges (meta, same order as shown on the page):
 *   loans:      loan_max_amount (number >= 0, nullable), loan_max_basic_multiple (number, nullable, x basic salary), loan_max_eos_share_percent
 *               (0-100, nullable), loan_max_instalments (integer 1-600), loan_one_open_at_a_time (flag), loan_min_service_months (integer 0-600; 0 = none)
 *   eos:        eos_days_per_year (0-366), eos_month_days (1-31), eos_year_days (360-366), eos_min_service_days (integer; below it nothing is due)
 *   settlement: leave_payout_enabled (flag), leave_payout_month_days (1-31)
 *   exit:       clearance_open_days_before (integer 0-365), clearance_sla_days (integer 0-60)
 *   probation:  probation_months (integer 1-24, blank = not set), probation_alert_days (integer 1-180)
 *   payroll:    payroll_hours_per_day (1-24, working hours of a day for undertime), ticket_pay_timing (select next_salary|advance: an annual-leave
 *               ticket allowance is paid in the first payroll month after the leave starts, or at once with the current payroll)
 *
 * index GET hra.money-settings.index (/hr-advanced/money-settings) -> Inertia 'HrAdvanced/MoneySettings/Index'
 *   props: settings: {key: S}, meta: {key: {group: loans|eos|settlement|exit|probation|payroll, type: number|integer|flag|select, min: number|null, max: number|null,
 *            nullable: bool, options: string[]|null (select only)}}, groups: string[], permissions: {manage: true}
 * update PUT hra.money-settings.update. Body: any subset of the keys above (flags as true/false/1/0; a nullable setting sent blank = no limit).
 *   Every key that is sent becomes confirmed. Validation errors per key. The changes are written to the audit log (old and new value).
 */
class MoneySettingsController extends HrAdvancedController
{
    private const GROUPS = [
        'loans' => ['loan_max_amount', 'loan_max_basic_multiple', 'loan_max_eos_share_percent', 'loan_max_instalments', 'loan_one_open_at_a_time', 'loan_min_service_months'],
        'eos' => ['eos_days_per_year', 'eos_month_days', 'eos_year_days', 'eos_min_service_days'],
        'settlement' => ['leave_payout_enabled', 'leave_payout_month_days'],
        'exit' => ['clearance_open_days_before', 'clearance_sla_days'],
        'probation' => ['probation_months', 'probation_alert_days'],
        'payroll' => ['payroll_hours_per_day', 'ticket_pay_timing'],
    ];

    public function index()
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $settings = [];
        $meta = [];
        foreach (self::GROUPS as $group => $keys) {
            foreach ($keys as $key) {
                [$type, $min, $max, $nullable] = MoneySettingsRequest::RULES[$key];
                $settings[$key] = [
                    'value' => MoneySettings::get($cid, $key), 'is_confirmed' => HrSetting::isConfirmed($cid, $key), 'default' => MoneySettings::DEFAULTS[$key] ?? null,
                ];
                $meta[$key] = ['group' => $group, 'type' => $type, 'min' => $min, 'max' => $max, 'nullable' => $nullable, 'options' => MoneySettings::SELECTS[$key] ?? null];
            }
        }

        return Inertia::render('HrAdvanced/MoneySettings/Index', [
            'settings' => $settings, 'meta' => $meta, 'groups' => array_keys(self::GROUPS), 'permissions' => ['manage' => true],
        ]);
    }

    public function update(MoneySettingsRequest $request)
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $data = $request->validated();
        DB::transaction(function () use ($cid, $data) {
            $changes = [];
            foreach ($data as $key => $value) {
                $old = MoneySettings::get($cid, $key);
                MoneySettings::save($cid, [$key => $value], auth()->id());
                $new = MoneySettings::get($cid, $key);
                if ($old !== $new) {
                    $changes[$key] = [$old, $new];
                }
            }
            if ($changes) {
                AuditLogger::record('hra_money_settings', 0, $cid, null, $changes);
            }
        });

        return back()->with('success', __('The settings have been saved.'));
    }
}
