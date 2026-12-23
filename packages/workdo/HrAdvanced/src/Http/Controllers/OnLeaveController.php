<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrLeaveAlert;
use Workdo\HrAdvanced\Models\HrLeavePolicy;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;

/**
 * On Leave: everyone whose approved leave has started and who has not been recorded back (undertime never shows here).
 * Needs view-hra-leave. Also lists the signed-in user's leave alerts (written by `hra:leave-sync`).
 *
 * OnLeaveRow: {leave_id, employee_id, employee_no, name, department|null, establishment: {name_en,name_ar}|null, kind, ticket_option,
 *              destination_country|null, airport: {name_en,name_ar}|null, start_date, end_date (approved), days_approved, days_taken (calendar days since start, today included),
 *              days_remaining (end - today; negative = overdue), flag: ok|due_soon|overdue}
 *   due_soon = due back within 14 days (days_remaining 0..14), overdue = days_remaining < 0.
 *
 * index GET hra.leave.on-leave -> Inertia 'HrAdvanced/Leave/OnLeave'
 *   props: rows: paginator<OnLeaveRow>, filters: {flag: ''|due_soon|overdue, kind, establishment_id, department_id, q, per_page},
 *          counts: {on_leave: int, due_soon: int, overdue: int},
 *          alerts: Array<{id, leave_id, employee_id, employee_no, employee_name|null, alert_type: due_back|overdue|expiry_overlap, document_code|null,
 *                         recipient_type: hr|superior, sent_at, read_at|null}> (latest 100 of mine),
 *          unread_alerts: int,
 *          options: {kinds, establishments: Opt[], departments: Array<{id, name}>}, permissions: {record_rejoin: bool}
 * read POST hra.leave.alerts.read  body: id? (one alert; none = mark all mine as read)
 */
class OnLeaveController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('view-hra-leave')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $today = now()->toDateString();
        $flag = in_array(request('flag'), ['due_soon', 'overdue'], true) ? request('flag') : '';
        $kind = in_array(request('kind'), HrLeavePolicy::KINDS, true) ? request('kind') : '';
        $estId = is_numeric(request('establishment_id')) ? (int) request('establishment_id') : null;
        $deptId = is_numeric(request('department_id')) ? (int) request('department_id') : null;
        $q = trim((string) request('q', '')) ?: null;
        $soon = now()->addDays(14)->toDateString();

        $base = function () use ($cid, $today) {
            $query = DB::table('hra_leave_details as d')
                ->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
                ->join('employees as e', 'e.id', '=', 'd.employee_id')
                ->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->leftJoin('departments as dep', 'dep.id', '=', 'e.department_id')
                ->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
                ->leftJoin('hra_establishments as es', 'es.id', '=', 'hp.establishment_id')
                ->leftJoin('hra_masters as ap', 'ap.id', '=', 'd.destination_airport_id')
                ->where('d.created_by', $cid)->where('a.created_by', $cid)->where('e.created_by', $cid)
                ->where('d.state', 'approved')->whereNull('d.returned_at')->whereNotIn('d.kind', LeaveRequestService::NO_REJOIN)
                ->whereDate('a.start_date', '<=', $today);
            EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');

            return $query;
        };

        $rows = $base()
            ->when($flag === 'overdue', fn ($w) => $w->whereDate('a.end_date', '<', $today))
            ->when($flag === 'due_soon', fn ($w) => $w->whereDate('a.end_date', '>=', $today)->whereDate('a.end_date', '<=', $soon))
            ->when($kind, fn ($w) => $w->where('d.kind', $kind))
            ->when($estId, fn ($w) => $w->where('hp.establishment_id', $estId))
            ->when($deptId, fn ($w) => $w->where('e.department_id', $deptId))
            ->when($q, function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('e.employee_id', 'like', $like)->orWhere('u.name', 'like', $like));
            })
            ->orderBy('a.end_date')->orderBy('d.id')
            ->select('d.leave_application_id as leave_id', 'd.employee_id', 'e.employee_id as employee_no', 'u.name', 'dep.department_name as department',
                'es.name_en as est_en', 'es.name_ar as est_ar', 'd.kind', 'd.ticket_option', 'd.destination_country', 'ap.name_en as ap_en', 'ap.name_ar as ap_ar',
                'a.start_date', 'a.end_date', 'd.days')
            ->paginate($this->paginationSize())->withQueryString();
        $now = now()->startOfDay();
        $rows->setCollection($rows->getCollection()->map(function ($r) use ($now) {
            $start = \Carbon\Carbon::parse($r->start_date)->startOfDay();
            $end = \Carbon\Carbon::parse($r->end_date)->startOfDay();
            $remaining = (int) $now->diffInDays($end, false);

            return [
                'leave_id' => $r->leave_id, 'employee_id' => $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->name, 'department' => $r->department,
                'establishment' => $r->est_en ? ['name_en' => $r->est_en, 'name_ar' => $r->est_ar] : null, 'kind' => $r->kind, 'ticket_option' => $r->ticket_option,
                'destination_country' => $r->destination_country, 'airport' => $r->ap_en ? ['name_en' => $r->ap_en, 'name_ar' => $r->ap_ar] : null,
                'start_date' => $start->toDateString(), 'end_date' => $end->toDateString(), 'days_approved' => (float) $r->days,
                'days_taken' => (int) $start->diffInDays($now) + 1, 'days_remaining' => $remaining,
                'flag' => $remaining < 0 ? 'overdue' : ($remaining <= 14 ? 'due_soon' : 'ok'),
            ];
        }));

        $alerts = DB::table('hra_leave_alerts as al')
            ->join('employees as e', 'e.id', '=', 'al.employee_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
            ->leftJoin('hra_documents as doc', function ($join) {
                $join->on('doc.id', '=', 'al.ref_id')->where('al.alert_type', '=', 'expiry_overlap');
            })->leftJoin('hra_document_types as dt', 'dt.id', '=', 'doc.document_type_id')
            ->where('al.created_by', $cid)->where('al.recipient_user_id', Auth::id())
            ->orderByDesc('al.sent_at')->orderByDesc('al.id')->limit(100)
            ->get(['al.id', 'al.leave_application_id', 'al.employee_id', 'e.employee_id as employee_no', 'u.name', 'al.alert_type', 'dt.code as document_code', 'al.recipient_type', 'al.sent_at', 'al.read_at']);

        return Inertia::render('HrAdvanced/Leave/OnLeave', [
            'rows' => $rows,
            'filters' => ['flag' => $flag, 'kind' => $kind, 'establishment_id' => $estId, 'department_id' => $deptId, 'q' => $q, 'per_page' => $this->paginationSize()],
            'counts' => [
                'on_leave' => $base()->count(),
                'due_soon' => $base()->whereDate('a.end_date', '>=', $today)->whereDate('a.end_date', '<=', $soon)->count(),
                'overdue' => $base()->whereDate('a.end_date', '<', $today)->count(),
            ],
            'alerts' => $alerts->map(fn ($a) => [
                'id' => $a->id, 'leave_id' => $a->leave_application_id, 'employee_id' => $a->employee_id, 'employee_no' => $a->employee_no, 'employee_name' => $a->name,
                'alert_type' => $a->alert_type, 'document_code' => $a->document_code, 'recipient_type' => $a->recipient_type,
                'sent_at' => substr((string) $a->sent_at, 0, 19), 'read_at' => $a->read_at ? substr((string) $a->read_at, 0, 19) : null,
            ])->values(),
            'unread_alerts' => HrLeaveAlert::forCompany($cid)->where('recipient_user_id', Auth::id())->whereNull('read_at')->count(),
            'options' => [
                'kinds' => HrLeavePolicy::KINDS, 'establishments' => $this->establishmentOptions(),
                'departments' => DB::table('departments')->where('created_by', $cid)->orderBy('department_name')->get(['id', 'department_name as name'])->all(),
            ],
            'permissions' => ['record_rejoin' => $this->can('record-hra-rejoin')],
        ]);
    }

    public function read()
    {
        request()->validate(['id' => ['nullable', 'integer']]);
        DB::table('hra_leave_alerts')->where('created_by', $this->cid())->where('recipient_user_id', Auth::id())->whereNull('read_at')
            ->when(request('id'), fn ($q, $id) => $q->where('id', $id))->update(['read_at' => now()]);

        return back();
    }
}
