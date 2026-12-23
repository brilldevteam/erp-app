<?php

namespace Workdo\HrAdvanced\Services\Money;

use Carbon\Carbon;

/**
 * End-of-service estimate. Default rule (all numbers are company settings, see MoneySettings, never hard-coded):
 *   amount = basic / eos_month_days x eos_days_per_year x years,   years = (service days - unpaid days) / eos_year_days
 * Below eos_min_service_days of service nothing is due (amount 0, eligible false). HR can replace the placeholder numbers
 * on the money settings page; rules beyond this simple formula are not known yet.
 *
 * Used by the form lookup, the loan limit (share of the estimate) and the final settlement.
 */
class EndOfServiceCalculator
{
    /**
     * @param string|\DateTimeInterface|null $joiningDate
     * @param string|\DateTimeInterface|null $asOfDate  null = today
     * @return array{years: float, amount: float, days_per_year: float, month_days: float, year_days: float, min_service_days: float,
     *               service_days: int, unpaid_days: float, basic_salary: float, daily_rate: float, eligible: bool}
     */
    public static function estimate(int $companyId, ?float $basicSalary, $joiningDate, $asOfDate = null, float $unpaidDays = 0): array
    {
        $daysPerYear = MoneySettings::number($companyId, 'eos_days_per_year') ?? 0.0;
        $monthDays = MoneySettings::number($companyId, 'eos_month_days');
        $monthDays = $monthDays !== null && $monthDays > 0 ? $monthDays : 30.0;
        $yearDays = MoneySettings::number($companyId, 'eos_year_days');
        $yearDays = $yearDays !== null && $yearDays > 0 ? $yearDays : 365.0;
        $minDays = max(0.0, MoneySettings::number($companyId, 'eos_min_service_days') ?? 0.0);
        $basic = max(0.0, (float) ($basicSalary ?? 0));
        $unpaid = max(0.0, $unpaidDays);

        $serviceDays = 0;
        if ($joiningDate !== null && $joiningDate !== '') {
            $from = Carbon::parse($joiningDate)->startOfDay();
            $to = ($asOfDate !== null && $asOfDate !== '' ? Carbon::parse($asOfDate) : Carbon::now())->startOfDay();
            $serviceDays = max(0, (int) round(($to->getTimestamp() - $from->getTimestamp()) / 86400));
        }
        $counted = max(0.0, $serviceDays - $unpaid);
        $years = round($counted / $yearDays, 4);
        $eligible = $serviceDays > 0 && $counted >= $minDays && $counted > 0;
        $daily = $basic / $monthDays;

        return [
            'years' => $years,
            'amount' => $eligible ? round($daily * $daysPerYear * $years, 2) : 0.0,
            'days_per_year' => $daysPerYear,
            'month_days' => $monthDays,
            'year_days' => $yearDays,
            'min_service_days' => $minDays,
            'service_days' => $serviceDays,
            'unpaid_days' => $unpaid,
            'basic_salary' => round($basic, 2),
            'daily_rate' => round($daily, 2),
            'eligible' => $eligible,
        ];
    }
}
