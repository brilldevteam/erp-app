<?php

namespace Workdo\HrAdvanced\Services\Leave;

use Carbon\Carbon;
use Workdo\Hrm\Models\Holiday;

/**
 * Day counting for leave. Calendar basis = every day from start to end inclusive.
 * Working basis = days whose weekday is in the company's Hrm `working_days` setting (JSON list of 0-6, Sunday = 0)
 * and that are not inside a Hrm Holiday. When the company has not set working days every weekday counts as working.
 */
class LeaveDays
{
    /** @var array<int, array<string, bool>> holiday date sets per company and range, cached per request */
    private array $holidayCache = [];

    public function workingWeekdays(int $companyId): array
    {
        $setting = function_exists('getCompanyAllSetting') ? (getCompanyAllSetting($companyId)['working_days'] ?? '') : '';
        $days = json_decode((string) $setting, true);

        return is_array($days) ? array_map('intval', $days) : [];
    }

    /** @return array<string, true> Y-m-d => true for every holiday date inside the range. */
    public function holidayDates(int $companyId, Carbon $from, Carbon $to): array
    {
        $key = $companyId . '|' . $from->toDateString() . '|' . $to->toDateString();
        if (isset($this->holidayCache[$key])) {
            return $this->holidayCache[$key];
        }
        $dates = [];
        $rows = Holiday::where('created_by', $companyId)
            ->whereDate('start_date', '<=', $to->toDateString())
            ->whereDate('end_date', '>=', $from->toDateString())
            ->get(['start_date', 'end_date']);
        foreach ($rows as $holiday) {
            $cursor = Carbon::parse($holiday->start_date->format('Y-m-d'))->max($from->copy()->startOfDay());
            $last = Carbon::parse($holiday->end_date->format('Y-m-d'))->min($to->copy()->startOfDay());
            while ($cursor->lte($last)) {
                $dates[$cursor->toDateString()] = true;
                $cursor->addDay();
            }
        }

        return $this->holidayCache[$key] = $dates;
    }

    public function count(int $companyId, Carbon|string $start, Carbon|string $end, string $basis = 'calendar'): int
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->startOfDay();
        if ($end->lt($start)) {
            return 0;
        }
        if ($basis !== 'working') {
            return (int) $start->diffInDays($end) + 1;
        }
        $weekdays = $this->workingWeekdays($companyId);
        $holidays = $this->holidayDates($companyId, $start, $end);
        $count = 0;
        for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
            if ($weekdays !== [] && !in_array($d->dayOfWeek, $weekdays, true)) {
                continue;
            }
            if (isset($holidays[$d->toDateString()])) {
                continue;
            }
            $count++;
        }

        return $count;
    }

    /** Holiday days strictly between two dates (both excluded), i.e. inside a delay window. */
    public function holidaysBetween(int $companyId, Carbon|string $afterDate, Carbon|string $beforeDate): int
    {
        $from = Carbon::parse($afterDate)->startOfDay()->addDay();
        $to = Carbon::parse($beforeDate)->startOfDay()->subDay();
        if ($to->lt($from)) {
            return 0;
        }

        return count($this->holidayDates($companyId, $from, $to));
    }
}
