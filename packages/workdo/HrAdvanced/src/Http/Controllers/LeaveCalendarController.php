<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Services\EstablishmentScope;

/**
 * Leave calendar: who is away in a month, per department, so a manager sees it before approving. Needs view-hra-leave-calendar.
 * Pending (requested) and approved/ended leave are shown; rejected and cancelled are not. Undertime is not shown.
 *
 * index GET hra.leave.calendar -> Inertia 'HrAdvanced/Leave/Calendar'
 *   props: month: 'YYYY-MM', days: Array<{date: 'Y-m-d', weekday: 0-6, is_holiday: bool}>,
 *          rows: paginator<{employee_id, employee_no, name, department|null, establishment|null,
 *                 leaves: Array<{leave_id, kind, state: requested|approved|ended, start_date, end_date}>}> (employees with leave in the month, 25 per page),
 *          daily_away: {date: int} (distinct employees away per day, for ALL matching employees, not only this page),
 *          holidays: Array<{name, start_date, end_date}>,
 *          filters: {month, department_id, establishment_id, per_page},
 *          options: {departments: Array<{id, name}>, establishments: Opt[]}
 */
class LeaveCalendarController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('view-hra-leave-calendar')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) request('month')) ? request('month') : now()->format('Y-m');
        $first = Carbon::createFromFormat('Y-m-d', $month . '-01')->startOfDay();
        $last = $first->copy()->endOfMonth()->startOfDay();
        $deptId = is_numeric(request('department_id')) ? (int) request('department_id') : null;
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;

        $base = function () use ($cid, $first, $last, $deptId, $estId) {
            $query = DB::table('hra_leave_details as d')
                ->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
                ->join('employees as e', 'e.id', '=', 'd.employee_id')
                ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
                ->where('d.created_by', $cid)->where('a.created_by', $cid)->where('e.created_by', $cid)
                ->whereIn('d.state', ['requested', 'approved', 'ended'])->where('d.kind', '!=', 'undertime')
                ->whereDate('a.start_date', '<=', $last->toDateString())->whereDate('a.end_date', '>=', $first->toDateString())
                ->when($deptId, fn ($w) => $w->where('e.department_id', $deptId))
                ->when($estId, fn ($w) => $w->where('hp.establishment_id', $estId));
            EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');

            return $query;
        };

        $employees = $base()->leftJoin('users as u', 'u.id', '=', 'e.user_id')->leftJoin('departments as dep', 'dep.id', '=', 'e.department_id')
            ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
            ->groupBy('e.id', 'e.employee_id', 'u.name', 'dep.department_name', 'es.name_en', 'es.name_ar')
            ->orderBy('dep.department_name')->orderBy('e.employee_id')
            ->select('e.id as employee_id', 'e.employee_id as employee_no', 'u.name', 'dep.department_name as department', 'es.name_en as est_en', 'es.name_ar as est_ar')
            ->paginate($this->paginationSize(25))->withQueryString();

        $ids = $employees->getCollection()->pluck('employee_id')->all();
        $leaves = $ids ? $base()->whereIn('d.employee_id', $ids)->orderBy('a.start_date')
            ->get(['d.employee_id', 'd.leave_application_id as leave_id', 'd.kind', 'd.state', 'a.start_date', 'a.end_date'])->groupBy('employee_id') : collect();
        $employees->setCollection($employees->getCollection()->map(fn ($r) => [
            'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->name, 'department' => $r->department,
            'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null,
            'leaves' => ($leaves[$r->employee_id] ?? collect())->map(fn ($l) => [
                'leave_id' => $l->leave_id, 'kind' => $l->kind, 'state' => $l->state, 'start_date' => substr((string) $l->start_date, 0, 10), 'end_date' => substr((string) $l->end_date, 0, 10),
            ])->values(),
        ]));

        // Distinct employees away per day across everyone who matches (not just this page).
        $daily = [];
        foreach ($base()->get(['d.employee_id', 'a.start_date', 'a.end_date']) as $l) {
            $from = Carbon::parse($l->start_date)->max($first);
            $to = Carbon::parse($l->end_date)->min($last);
            for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
                $daily[$d->toDateString()][$l->employee_id] = true;
            }
        }
        $daily = array_map('count', $daily);

        $holidays = DB::table('holidays')->where('created_by', $cid)->whereDate('start_date', '<=', $last->toDateString())->whereDate('end_date', '>=', $first->toDateString())
            ->orderBy('start_date')->get(['name', 'start_date', 'end_date'])->map(fn ($h) => ['name' => $h->name, 'start_date' => substr((string) $h->start_date, 0, 10), 'end_date' => substr((string) $h->end_date, 0, 10)])->values();
        $days = [];
        for ($d = $first->copy(); $d->lte($last); $d->addDay()) {
            $date = $d->toDateString();
            $days[] = ['date' => $date, 'weekday' => $d->dayOfWeek, 'is_holiday' => $holidays->contains(fn ($h) => $h['start_date'] <= $date && $h['end_date'] >= $date)];
        }

        return Inertia::render('HrAdvanced/Leave/Calendar', [
            'month' => $month,
            'days' => $days,
            'rows' => $employees,
            'daily_away' => (object) $daily,
            'holidays' => $holidays,
            'filters' => ['month' => $month, 'department_id' => $deptId, 'establishment_id' => $estId, 'per_page' => $this->paginationSize(25)],
            'options' => [
                'departments' => DB::table('departments')->where('created_by', $cid)->orderBy('department_name')->get(['id', 'department_name as name'])->all(),
                'establishments' => $this->establishmentOptions(),
            ],
        ]);
    }
}
