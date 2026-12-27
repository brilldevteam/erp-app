<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Reports\ControlCenter;

/**
 * HR home (manage-hr-advanced). Everything is limited to the user's establishments.
 *
 * index GET hra.dashboard -> Inertia 'HrAdvanced/Dashboard'
 *   props: employees_total: int,
 *          by_status: {working, on_leave, absconded, under_cancellation, cancelled, transferred, none: int}  (none = employee without a profile),
 *          documents: {expiring_30, expiring_60, expiring_90, expired: int} (current documents; buckets do not overlap: 0-30, 31-60, 61-90 days),
 *          passports: {not_in_safe: int, never_recorded: int},
 *          missing_core_documents: int (employees lacking a current core document)
 *
 *   Control center props (Release 4, all additive). Each block is null when the user lacks the permission of the page it links to; everything is
 *   limited to the company and the user's establishments; counts never include employees outside the scope.
 *   headcount|null (view- or manage-hra-profiles): {total, working, on_leave, under_cancellation, absconded, cancelled, transferred, no_profile: int}
 *   document_types|null (view- or manage-hra-documents): Array<{code (qid|passport|work_permit|health_card|driving_licence|health_certificate), document_type_id,
 *        name_en, name_ar|null, expired, expiring_30, expiring_60, expiring_90: int}> (current documents; buckets 0-30, 31-60, 61-90 days; only types the company has)
 *   leave_monitor|null (view-hra-leave): {away_now, due_back_14_days, overdue_to_return: int} (same rule as the On Leave page)
 *   pending_approvals|null (view-hra-approvals-all): {total: int, by_form: Array<{template_code, name_en, name_ar|null, count}> (form templates, then other chains by chain code),
 *        by_approver: Array<{user_id, user_name, count}> (top 10, requests waiting on that user), oldest_days: int|null, mine: int (steps waiting for the signed-in user)}
 *   open_exits|null (view-hra-exit): {open: int, clearance_overdue: int (open cases with a task past its due date)}
 *   loans|null (view-hra-loans): {open_count: int, balance_outstanding: number|"****" (masked without view-hra-sensitive-data), instalments_due_this_month: int, masked: bool}
 *        (stored loan balances; nothing is recalculated on this page)
 *   passport_custody|null (manage-hra-passport-custody): {with_hr (holder hr_safe), with_employee (holder employee), out_of_country (employees on approved leave not yet
 *        back whose leave has a destination country), with_others (pro/embassy/sponsor/other), never_recorded: int}
 *   alerts_unread: int (unread document + work alerts addressed to me; any signed-in user)
 *   links: {[tilePath]: {route, query}} the filtered page each tile opens, e.g. "headcount.working" -> {route: "hra.employees.index", query: {status: "working"}},
 *        "document_types.qid.expired" -> {route: "hra.documents.index", query: {status: "expired", document_type_id: 12}}, "leave_monitor.overdue_to_return" ->
 *        {route: "hra.leave.on-leave", query: {flag: "overdue"}}, "open_exits.clearance_overdue" -> {route: "hra.exits.index", query: {overdue: 1}},
 *        "passport_custody.with_hr" -> {route: "hra.passport.index", query: {holder: "hr_safe"}}, "alerts_unread", "approvals_mine", "employees_total",
 *        "by_status.<status>", "documents.<bucket>", "passports.not_in_safe|never_recorded", "missing_core_documents". Only some paths are filterable on their target page:
 *        pending_approvals.* opens hra.approvals.requests?status=pending (no per-form or per-approver filter there), loans.* opens hra.loans.index?status=active,
 *        passport_custody.out_of_country opens the On Leave page (no destination filter).
 *   report_access: {view: bool, export: bool} (view-hra-reports / export-hra-reports) to show the "Reports" shortcut.
 */
class HrDashboardController extends HrAdvancedController
{
    public function index()
    {
        if (!$this->can('manage-hr-advanced')) {
            return $this->denied();
        }
        $cid = $this->cid();

        $employees = fn () => EstablishmentScope::applyToEmployees(DB::table('employees as e')->where('e.created_by', $cid), Auth::user(), $cid, 'e');

        $byStatus = array_fill_keys(HrEmployeeProfile::STATUSES, 0) + ['none' => 0];
        $rows = $employees()->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->selectRaw('hp.status as status, count(*) as total')->groupBy('hp.status')->get();
        foreach ($rows as $row) {
            $byStatus[$row->status ?? 'none'] = (int) $row->total;
        }

        $today = now()->startOfDay();
        $docs = fn () => HrEmployeeProfile::whereCurrentStaff(EstablishmentScope::applyToEmployees(
            DB::table('hra_documents as d')->join('employees as e', 'e.id', '=', 'd.employee_id')
                ->where('d.created_by', $cid)->where('e.created_by', $cid)->where('d.is_current', true)->whereNotNull('d.expiry_date'),
            Auth::user(), $cid, 'e'));
        $between = fn (int $from, int $to) => $docs()->whereBetween('d.expiry_date', [$today->copy()->addDays($from)->toDateString(), $today->copy()->addDays($to)->toDateString()])->count();

        $passports = (new PassportCustodyController())->latestQuery();
        $notInSafe = (clone $passports)->whereNotNull('m.id')->where('m.holder', '!=', 'hr_safe')->count();
        $never = (clone $passports)->whereNull('m.id')->count();

        return Inertia::render('HrAdvanced/Dashboard', (new ControlCenter())->build($cid, Auth::user()) + [
            'employees_total' => array_sum($byStatus) - array_sum(array_intersect_key($byStatus, array_flip(HrEmployeeProfile::FORMER))),
            'by_status' => $byStatus,
            'documents' => [
                'expiring_30' => $between(0, 30),
                'expiring_60' => $between(31, 60),
                'expiring_90' => $between(61, 90),
                'expired' => $docs()->whereDate('d.expiry_date', '<', $today)->count(),
            ],
            'passports' => ['not_in_safe' => $notInSafe, 'never_recorded' => $never],
            'missing_core_documents' => $this->missingCoreCount(),
        ]);
    }

    private function missingCoreCount(): int
    {
        $cid = $this->cid();
        $typeIds = DB::table('hra_document_types')->where('created_by', $cid)->where('is_core', true)->where('is_active', true)->pluck('id');
        if ($typeIds->isEmpty()) {
            return 0;
        }
        $query = DB::table('employees as e')->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->where('e.created_by', $cid)
            ->where(fn ($q) => $q->whereNull('hp.status')->orWhereNotIn('hp.status', ['cancelled', 'transferred']))
            ->where(function ($q) use ($typeIds, $cid) {
                foreach ($typeIds as $id) {
                    $q->orWhereNotExists(fn ($s) => $s->select(DB::raw(1))->from('hra_documents as d')->whereColumn('d.employee_id', 'e.id')
                        ->where('d.created_by', $cid)->where('d.is_current', true)->where('d.document_type_id', $id));
                }
            });
        EstablishmentScope::applyToEmployees($query, Auth::user(), $cid, 'e');

        return $query->count();
    }
}
