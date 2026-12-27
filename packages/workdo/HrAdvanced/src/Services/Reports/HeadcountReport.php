<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;

/** Headcount of working staff (employees whose status is not cancelled or transferred) by department, location, establishment, top jobs, nationality, grade, gender. */
class HeadcountReport extends AbstractReport
{
    public function key(): string
    {
        return 'headcount';
    }

    public function title(): string
    {
        return __('Headcount');
    }

    public function titleAr(): string
    {
        return 'عدد الموظفين';
    }

    public function filters(): array
    {
        return ReportFilters::EMPLOYEE;
    }

    public function defaultRange(): ?array
    {
        return null;
    }

    public function run(int $companyId, User $user, array $filters): array
    {
        $base = fn () => $this->employees($companyId, $user, $filters)
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', ['cancelled', 'transferred']));

        $dimensions = [
            ['department', __('Department'), fn () => $base()->leftJoin('departments as d', 'd.id', '=', 'e.department_id'), ['d.id'], 'd.department_name', null, null],
            ['work_location', __('Work location'), fn () => $base()->leftJoin('hra_masters as m', 'm.id', '=', 'hp.work_location_id'), ['m.id'], 'm.name_en', 'm.name_ar', null],
            ['establishment', __('Establishment'), fn () => $base()->leftJoin('hra_establishments as m', 'm.id', '=', 'hp.establishment_id'), ['m.id'], 'm.name_en', 'm.name_ar', null],
            ['job_title', __('Top jobs'), fn () => $base()->leftJoin('hra_masters as m', 'm.id', '=', 'hp.job_title_id'), ['m.id'], 'm.name_en', 'm.name_ar', 10],
            ['nationality', __('Nationality'), fn () => $base()->leftJoin('hra_masters as m', 'm.id', '=', 'hp.nationality_id'), ['m.id'], 'm.name_en', 'm.name_ar', null],
            ['grade', __('Grade'), fn () => $base()->leftJoin('hra_masters as m', 'm.id', '=', 'hp.grade_id'), ['m.id'], 'm.name_en', 'm.name_ar', null],
            ['gender', __('Gender'), fn () => $base(), ['e.gender'], 'e.gender', null, null],
        ];

        $rows = [];
        $charts = [];
        foreach ($dimensions as [$key, $label, $query, $groupIds, $en, $ar, $limit]) {
            $q = $query()->selectRaw("{$en} as label_en, " . ($ar ?: 'null') . ' as label_ar, count(*) as c')
                ->groupBy(array_values(array_unique(array_filter([...$groupIds, $en, $ar]))))->orderByDesc('c')->orderBy($en);
            if ($limit) {
                $q->limit($limit);
            }
            $points = [];
            foreach ($q->get() as $r) {
                $rows[] = ['group' => $label, 'label' => $this->dash($r->label_en), 'label_ar' => $r->label_ar, 'count' => (int) $r->c];
                $points[] = ['label' => $this->dash($r->label_en), 'value' => (int) $r->c];
            }
            $charts[$key] = $points;
        }
        $total = (int) $base()->count();

        return [
            'columns' => [
                ['key' => 'group', 'label' => __('Group'), 'type' => 'text'],
                ['key' => 'label', 'label' => __('Name'), 'type' => 'text'],
                ['key' => 'label_ar', 'label' => __('Name (Arabic)'), 'type' => 'text'],
                ['key' => 'count', 'label' => __('Employees'), 'type' => 'number'],
            ],
            'rows' => $rows,
            'totals' => ['count' => $total],
            'chart' => $this->chart('bar', [$this->series(__('Department'), $charts['department']), $this->series(__('Nationality'), $charts['nationality'])]),
        ];
    }
}
