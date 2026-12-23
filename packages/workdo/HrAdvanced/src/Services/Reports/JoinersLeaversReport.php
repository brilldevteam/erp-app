<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrExitCase;

/** Joiners (date of joining) and leavers (closed exit cases, by last working day and exit type) by month. */
class JoinersLeaversReport extends AbstractReport
{
    public function key(): string
    {
        return 'joiners_leavers';
    }

    public function title(): string
    {
        return __('Joiners and leavers');
    }

    public function titleAr(): string
    {
        return 'المنضمون والمغادرون';
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        [$from, $to] = [$filters['date_from'], $filters['date_to']];
        $joiners = $this->employees($companyId, $user, $filters)->whereNotNull('e.date_of_joining')
            ->whereBetween('e.date_of_joining', [$from, $to])
            ->selectRaw($this->month('e.date_of_joining') . ' as m, count(*) as c')->groupBy('m')->pluck('c', 'm');

        $leavers = $this->employees($companyId, $user, $filters)
            ->join('hra_exit_cases as c', function ($join) use ($companyId) {
                $join->on('c.employee_id', '=', 'e.id')->where('c.created_by', '=', $companyId);
            })
            ->where('c.status', 'closed')->whereBetween('c.last_working_day', [$from, $to])
            ->selectRaw($this->month('c.last_working_day') . ' as m, c.exit_type as t, count(*) as c')->groupBy('m', 't')->get();
        $byMonth = [];
        foreach ($leavers as $r) {
            $byMonth[$r->m][$r->t] = (int) $r->c;
        }

        $columns = [
            ['key' => 'month', 'label' => __('Month'), 'type' => 'text'],
            ['key' => 'joiners', 'label' => __('Joiners'), 'type' => 'number'],
            ['key' => 'leavers', 'label' => __('Leavers'), 'type' => 'number'],
            ['key' => 'net', 'label' => __('Net change'), 'type' => 'number'],
        ];
        foreach (HrExitCase::TYPES as $type) {
            $columns[] = ['key' => 'type_' . $type, 'label' => $this->exitTypeLabel($type), 'type' => 'number'];
        }

        $rows = [];
        $totals = array_fill_keys(array_column($columns, 'key'), 0);
        $totals['month'] = __('Total');
        $joinPoints = $leavePoints = [];
        foreach (ReportFilters::months($from, $to) as $month) {
            $j = (int) ($joiners[$month] ?? 0);
            $types = $byMonth[$month] ?? [];
            $l = array_sum($types);
            $row = ['month' => $month, 'joiners' => $j, 'leavers' => $l, 'net' => $j - $l];
            foreach (HrExitCase::TYPES as $type) {
                $row['type_' . $type] = (int) ($types[$type] ?? 0);
            }
            foreach ($row as $k => $v) {
                if ($k !== 'month') {
                    $totals[$k] += $v;
                }
            }
            $rows[] = $row;
            $joinPoints[] = ['label' => $month, 'value' => $j];
            $leavePoints[] = ['label' => $month, 'value' => $l];
        }

        return [
            'columns' => $columns, 'rows' => $rows, 'totals' => $totals,
            'chart' => $this->chart('line', [$this->series(__('Joiners'), $joinPoints), $this->series(__('Leavers'), $leavePoints)]),
        ];
    }
}
