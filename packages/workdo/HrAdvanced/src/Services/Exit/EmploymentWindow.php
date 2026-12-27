<?php

namespace Workdo\HrAdvanced\Services\Exit;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The part of a pay period during which the employee is employed: from the joining date (Hrm employees.date_of_joining) to the last
 * working day of an approved exit (case status clearance, settlement or closed). Used by the payroll hook for pro-rata first and final months.
 *
 * Returns ['start' => Carbon, 'end' => Carbon] (dates at start of day). The full period when nothing limits it or the data is missing.
 * When the employee is not employed at all in the period (joined after it, or left before it) start is AFTER end: callers test
 * `$window['start']->gt($window['end'])`. Never throws.
 */
class EmploymentWindow
{
    /** @return array{start: Carbon, end: Carbon} */
    public function forPeriod(int $companyId, int $employeeId, Carbon $periodStart, Carbon $periodEnd): array
    {
        $start = $periodStart->copy()->startOfDay();
        $end = $periodEnd->copy()->startOfDay();
        try {
            $joined = DB::table('employees')->where('created_by', $companyId)->where('id', $employeeId)->value('date_of_joining');
            if ($joined) {
                $join = Carbon::parse($joined)->startOfDay();
                if ($join->gt($start)) {
                    $start = $join;
                }
            }
            if (Schema::hasTable('hra_exit_cases')) {
                $last = DB::table('hra_exit_cases')->where('created_by', $companyId)->where('employee_id', $employeeId)
                    ->whereIn('status', ['clearance', 'settlement', 'closed'])->orderByDesc('id')->value('last_working_day');
                if ($last) {
                    $leave = Carbon::parse($last)->startOfDay();
                    if ($leave->lt($end)) {
                        $end = $leave;
                    }
                }
            }
        } catch (\Throwable $e) {
            report($e);

            return ['start' => $periodStart->copy()->startOfDay(), 'end' => $periodEnd->copy()->startOfDay()];
        }

        return ['start' => $start, 'end' => $end];
    }
}
