<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/** Approved and finished leave by month and leave type, with the sick and unplanned-absence trend and the days of late return. */
class LeaveTakenReport extends AbstractReport
{
    /** Kinds counted as unplanned absence in the trend. */
    public const ABSENCE_KINDS = ['unpaid', 'emergency'];

    public function key(): string
    {
        return 'leave_taken';
    }

    public function title(): string
    {
        return __('Leave taken');
    }

    public function titleAr(): string
    {
        return 'الإجازات المستخدمة';
    }

    public function permission(): string
    {
        return 'view-hra-leave';
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        $rows = $this->employees($companyId, $user, $filters)
            ->join('hra_leave_details as d', function ($join) use ($companyId) {
                $join->on('d.employee_id', '=', 'e.id')->where('d.created_by', '=', $companyId);
            })
            ->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
            ->whereIn('d.state', ['approved', 'ended'])->whereBetween('a.start_date', [$filters['date_from'], $filters['date_to']])
            ->selectRaw($this->month('a.start_date') . ' as m, d.kind as kind, count(*) as requests, coalesce(sum(d.days), 0) as days, coalesce(sum(case when d.delay_days > 0 then d.delay_days else 0 end), 0) as delay_days')
            ->groupBy('m', 'kind')->orderBy('m')->orderBy('kind')->get();

        $data = [];
        $sick = $absence = [];
        $totals = ['requests' => 0, 'days' => 0.0, 'delay_days' => 0.0];
        foreach ($rows as $r) {
            $data[] = ['month' => $r->m, 'kind' => $this->kindLabel($r->kind), 'requests' => (int) $r->requests, 'days' => round((float) $r->days, 2), 'delay_days' => round((float) $r->delay_days, 2)];
            $totals['requests'] += (int) $r->requests;
            $totals['days'] += (float) $r->days;
            $totals['delay_days'] += (float) $r->delay_days;
            if ($r->kind === 'sick') {
                $sick[$r->m] = ($sick[$r->m] ?? 0) + (float) $r->days;
            }
            if (in_array($r->kind, self::ABSENCE_KINDS, true)) {
                $absence[$r->m] = ($absence[$r->m] ?? 0) + (float) $r->days;
            }
        }
        $totals['days'] = round($totals['days'], 2);
        $totals['delay_days'] = round($totals['delay_days'], 2);
        $months = ReportFilters::months($filters['date_from'], $filters['date_to']);

        return [
            'columns' => [
                ['key' => 'month', 'label' => __('Month'), 'type' => 'text'],
                ['key' => 'kind', 'label' => __('Leave type'), 'type' => 'text'],
                ['key' => 'requests', 'label' => __('Requests'), 'type' => 'number'],
                ['key' => 'days', 'label' => __('Days'), 'type' => 'number'],
                ['key' => 'delay_days', 'label' => __('Delay days'), 'type' => 'number'],
            ],
            'rows' => $data,
            'totals' => ['month' => __('Total')] + $totals,
            'chart' => $this->chart('line', [
                $this->series(__('Sick leave days'), array_map(fn ($m) => ['label' => $m, 'value' => round($sick[$m] ?? 0, 2)], $months)),
                $this->series(__('Absence days'), array_map(fn ($m) => ['label' => $m, 'value' => round($absence[$m] ?? 0, 2)], $months)),
            ]),
        ];
    }
}
