<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/**
 * Monthly salary cost of working staff (basic + allowances) by department and establishment, and the increments granted in the period.
 * Every money figure, the totals and the chart are hidden without view-hra-sensitive-data (headcounts stay).
 */
class SalaryCostReport extends AbstractReport
{
    public function key(): string
    {
        return 'salary_cost';
    }

    public function title(): string
    {
        return __('Salary cost');
    }

    public function titleAr(): string
    {
        return 'تكلفة الرواتب';
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        $money = $this->canSeeMoney($user);
        $allow = 'coalesce(hp.accommodation_allowance,0) + coalesce(hp.transport_allowance,0) + coalesce(hp.other_allowance,0) + coalesce(hp.mobile_allowance,0)';
        $base = fn () => $this->employees($companyId, $user, $filters)
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', ['cancelled', 'transferred']));
        $increments = fn () => $this->employees($companyId, $user, $filters)
            ->join('hra_salary_history as s', function ($join) use ($companyId) {
                $join->on('s.employee_id', '=', 'e.id')->where('s.created_by', '=', $companyId);
            })->whereBetween('s.effective_date', [$filters['date_from'], $filters['date_to']]);

        $groups = [
            [__('Department'), fn () => $base()->leftJoin('departments as g', 'g.id', '=', 'e.department_id'), fn () => $increments()->leftJoin('departments as g', 'g.id', '=', 'e.department_id'), 'g.id', 'g.department_name', null],
            [__('Establishment'), fn () => $base()->leftJoin('hra_establishments as g', 'g.id', '=', 'hp.establishment_id'), fn () => $increments()->leftJoin('hra_establishments as g', 'g.id', '=', 'hp.establishment_id'), 'g.id', 'g.name_en', 'g.name_ar'],
        ];

        $rows = [];
        $points = [];
        $tot = ['headcount' => 0, 'basic' => 0.0, 'allow' => 0.0, 'inc_count' => 0, 'inc_amount' => 0.0];
        foreach ($groups as $gi => [$label, $cost, $inc, $idCol, $en, $ar]) {
            $cols = array_values(array_filter([$idCol, $en, $ar]));
            $data = $cost()->selectRaw("{$idCol} as gid, {$en} as label_en, " . ($ar ?: 'null') . " as label_ar, count(*) as c, coalesce(sum(e.basic_salary),0) as basic, coalesce(sum({$allow}),0) as allow")
                ->groupBy($cols)->orderBy($en)->get();
            $incData = $inc()->selectRaw("{$idCol} as gid, count(*) as c, coalesce(sum(s.increment_amount),0) as amount")->groupBy($idCol)->get()->keyBy(fn ($r) => (string) $r->gid);
            foreach ($data as $r) {
                $i = $incData[(string) $r->gid] ?? null;
                $rows[] = [
                    'group' => $label, 'label' => $this->dash($r->label_en), 'label_ar' => $r->label_ar, 'headcount' => (int) $r->c,
                    'basic_salary' => $this->money($r->basic, $money), 'allowances' => $this->money($r->allow, $money), 'total_salary' => $this->money((float) $r->basic + (float) $r->allow, $money),
                    'increments_count' => (int) ($i->c ?? 0), 'increments_amount' => $this->money($i->amount ?? 0, $money),
                ];
                if ($gi === 0) {
                    $tot['headcount'] += (int) $r->c;
                    $tot['basic'] += (float) $r->basic;
                    $tot['allow'] += (float) $r->allow;
                    $tot['inc_count'] += (int) ($i->c ?? 0);
                    $tot['inc_amount'] += (float) ($i->amount ?? 0);
                    $points[] = ['label' => $this->dash($r->label_en), 'value' => round((float) $r->basic + (float) $r->allow, 2)];
                }
            }
        }

        $result = [
            'columns' => [
                ['key' => 'group', 'label' => __('Group'), 'type' => 'text'],
                ['key' => 'label', 'label' => __('Name'), 'type' => 'text'],
                ['key' => 'label_ar', 'label' => __('Name (Arabic)'), 'type' => 'text'],
                ['key' => 'headcount', 'label' => __('Employees'), 'type' => 'number'],
                ['key' => 'basic_salary', 'label' => __('Basic salary'), 'type' => 'money'],
                ['key' => 'allowances', 'label' => __('Allowances'), 'type' => 'money'],
                ['key' => 'total_salary', 'label' => __('Total salary'), 'type' => 'money'],
                ['key' => 'increments_count', 'label' => __('Increments'), 'type' => 'number'],
                ['key' => 'increments_amount', 'label' => __('Increment amount'), 'type' => 'money'],
            ],
            'rows' => $rows,
            'totals' => [
                'group' => __('Total'), 'headcount' => $tot['headcount'], 'basic_salary' => $this->money($tot['basic'], $money), 'allowances' => $this->money($tot['allow'], $money),
                'total_salary' => $this->money($tot['basic'] + $tot['allow'], $money), 'increments_count' => $tot['inc_count'], 'increments_amount' => $this->money($tot['inc_amount'], $money),
            ],
            'masked' => !$money,
        ];
        if ($money) {
            $result['chart'] = $this->chart('bar', [$this->series(__('Total salary'), $points)]);
        }

        return $result;
    }
}
