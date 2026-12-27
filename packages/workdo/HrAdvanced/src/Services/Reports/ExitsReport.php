<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Carbon\Carbon;
use Workdo\HrAdvanced\Models\HrExitCase;

/**
 * Exit cases (by last working day) by month, exit type, department and work location; the average days from clearance opening to closing
 * and the open clearances that have a task past its due date (today, not limited to the period).
 */
class ExitsReport extends AbstractReport
{
    public function key(): string
    {
        return 'exits';
    }

    public function title(): string
    {
        return __('Exits');
    }

    public function titleAr(): string
    {
        return 'حالات إنهاء الخدمة';
    }

    public function permission(): string
    {
        return 'view-hra-exit';
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        [$from, $to] = [$filters['date_from'], $filters['date_to']];
        $cases = fn () => $this->employees($companyId, $user, $filters)
            ->join('hra_exit_cases as c', function ($join) use ($companyId) {
                $join->on('c.employee_id', '=', 'e.id')->where('c.created_by', '=', $companyId);
            })
            ->where('c.status', '!=', 'cancelled')->whereBetween('c.last_working_day', [$from, $to]);
        $count = "count(*) as cases, sum(case when c.status = 'closed' then 1 else 0 end) as closed";

        $rows = [];
        $monthPoints = [];
        $add = function (string $group, $query, string $cols, callable $label) use (&$rows) {
            foreach ($query->selectRaw($cols)->get() as $r) {
                [$en, $ar] = $label($r);
                $rows[] = ['group' => $group, 'label' => $en, 'label_ar' => $ar, 'cases' => (int) $r->cases, 'closed' => (int) $r->closed];
            }
        };

        $byMonth = $cases()->groupBy('m')->orderBy('m');
        foreach ($byMonth->selectRaw($this->month('c.last_working_day') . " as m, {$count}")->get() as $r) {
            $rows[] = ['group' => __('Month'), 'label' => $r->m, 'label_ar' => null, 'cases' => (int) $r->cases, 'closed' => (int) $r->closed];
            $monthPoints[] = ['label' => $r->m, 'value' => (int) $r->cases];
        }
        $add(__('Exit type'), $cases()->groupBy('c.exit_type')->orderBy('c.exit_type'), "c.exit_type as t, {$count}", fn ($r) => [$this->exitTypeLabel($r->t), null]);
        $add(__('Department'), $cases()->leftJoin('departments as g', 'g.id', '=', 'e.department_id')->groupBy('g.id', 'g.department_name')->orderBy('g.department_name'),
            "g.department_name as n, {$count}", fn ($r) => [$this->dash($r->n), null]);
        $add(__('Work location'), $cases()->leftJoin('hra_masters as g', 'g.id', '=', 'hp.work_location_id')->groupBy('g.id', 'g.name_en', 'g.name_ar')->orderBy('g.name_en'),
            "g.name_en as n, g.name_ar as na, {$count}", fn ($r) => [$this->dash($r->n), $r->na]);

        $closed = $cases()->where('c.status', 'closed')->whereNotNull('c.clearance_opens_on')->whereNotNull('c.closed_at')->get(['c.clearance_opens_on', 'c.closed_at']);
        $days = $closed->map(fn ($r) => max(0, Carbon::parse($r->clearance_opens_on)->startOfDay()->diffInDays(Carbon::parse($r->closed_at)->startOfDay())));
        $avg = $days->isEmpty() ? null : round((float) $days->avg(), 1);

        $pastDue = (int) $this->employees($companyId, $user, $filters)
            ->join('hra_exit_cases as c', function ($join) use ($companyId) {
                $join->on('c.employee_id', '=', 'e.id')->where('c.created_by', '=', $companyId);
            })
            ->whereIn('c.status', HrExitCase::OPEN_STATUSES)
            ->whereExists(function ($w) {
                $w->selectRaw('1')->from('hra_exit_tasks as t')->whereColumn('t.exit_case_id', 'c.id')->where('t.status', 'open')->where('t.due_date', '<', now()->toDateString());
            })->count();

        $total = (int) $cases()->count();

        return [
            'columns' => [
                ['key' => 'group', 'label' => __('Group'), 'type' => 'text'],
                ['key' => 'label', 'label' => __('Name'), 'type' => 'text'],
                ['key' => 'label_ar', 'label' => __('Name (Arabic)'), 'type' => 'text'],
                ['key' => 'cases', 'label' => __('Exit cases'), 'type' => 'number'],
                ['key' => 'closed', 'label' => __('Closed'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'totals' => ['cases' => $total, 'average_days_to_clear' => $avg, 'clearances_past_due' => $pastDue],
            'chart' => $this->chart('bar', [$this->series(__('Exit cases'), $monthPoints)]),
        ];
    }
}
