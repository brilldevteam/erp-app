<?php

namespace Workdo\HrAdvanced\Services\Reports;

use Carbon\Carbon;

/** Turns request input into the one filter array every report reads. Unknown keys are dropped, bad values become null. */
class ReportFilters
{
    public const KEYS = ['establishment_id', 'work_location_id', 'department_id', 'nationality_id', 'grade_id', 'date_from', 'date_to', 'q', 'employee_id'];

    /** Employee dimension filters (applied to every report through the employee row). */
    public const EMPLOYEE = ['establishment_id', 'work_location_id', 'department_id', 'nationality_id', 'grade_id'];

    /** A range is never longer than this many months (the month tables stay small). */
    public const MAX_MONTHS = 60;

    /** @param string[] $allowed the filter keys the report understands */
    public static function normalise(array $input, array $allowed, ?array $defaultRange): array
    {
        $int = fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        $date = function ($v) {
            if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->startOfDay()->toDateString();
            } catch (\Throwable $e) {
                return null;
            }
        };

        $out = array_fill_keys(self::KEYS, null);
        foreach (self::EMPLOYEE as $key) {
            $out[$key] = in_array($key, $allowed, true) ? $int($input[$key] ?? null) : null;
        }
        $out['employee_id'] = in_array('employee_id', $allowed, true) ? $int($input['employee_id'] ?? null) : null;
        $out['q'] = in_array('q', $allowed, true) ? (trim((string) ($input['q'] ?? '')) ? mb_substr(trim((string) $input['q']), 0, 100) : null) : null;

        if ($defaultRange !== null && in_array('date_from', $allowed, true)) {
            $from = $date($input['date_from'] ?? null) ?? $defaultRange['from'];
            $to = $date($input['date_to'] ?? null) ?? $defaultRange['to'];
            if ($to < $from) {
                [$from, $to] = [$to, $from];
            }
            $min = Carbon::parse($to)->subMonths(self::MAX_MONTHS)->startOfMonth()->toDateString();
            $out['date_from'] = max($from, $min);
            $out['date_to'] = $to;
        }

        return $out;
    }

    /** Month keys ('Y-m') from the first to the last month of the range. */
    public static function months(string $from, string $to): array
    {
        $months = [];
        for ($c = Carbon::parse($from)->startOfMonth(), $end = Carbon::parse($to)->startOfMonth(); $c->lte($end); $c->addMonth()) {
            $months[] = $c->format('Y-m');
        }

        return $months;
    }
}
