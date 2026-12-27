<?php

namespace Workdo\HrAdvanced\Services\Approval;

use Carbon\Carbon;
use Workdo\HrAdvanced\Services\Leave\LeaveDays;

/** Adds working days (company weekdays from Hrm settings, minus Hrm holidays) to a moment; the time of day is kept. */
class WorkingDayClock
{
    public function __construct(private LeaveDays $days)
    {
    }

    public function addWorkingDays(int $companyId, Carbon $from, int $days): Carbon
    {
        $cursor = $from->copy();
        if ($days <= 0) {
            return $cursor;
        }
        $weekdays = $this->days->workingWeekdays($companyId);
        $holidays = $this->days->holidayDates($companyId, $from->copy()->startOfDay(), $from->copy()->addDays($days * 7 + 60)->startOfDay());
        $added = 0;
        $guard = 0;
        while ($added < $days && $guard++ < 800) {
            $cursor->addDay();
            if ($weekdays !== [] && !in_array($cursor->dayOfWeek, $weekdays, true)) {
                continue;
            }
            if (isset($holidays[$cursor->toDateString()])) {
                continue;
            }
            $added++;
        }

        return $cursor;
    }
}
