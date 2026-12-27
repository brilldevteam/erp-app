<?php

namespace Workdo\HrAdvanced\Services\Reports;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Http\Controllers\PassportCustodyController;
use Workdo\HrAdvanced\Models\HrDocumentType;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrLoanInstalment;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\HrAdvanced\Services\Leave\LeaveRequestService;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Numbers of the HR control center (added to the HR home props by HrDashboardController). Every block is only built when the user has the
 * permission of the page it links to (else null), everything is limited to the company and the user's establishments, and each figure is one
 * aggregate query (no per-employee loops). Nothing is cached and nothing is written (loan balances are the stored balances).
 *
 * `links` maps a tile path to {route, query}: the filtered list page the tile opens (route names of the HR Advanced pages).
 */
class ControlCenter
{
    /** Document types with a bucket row on the control center (document type codes). */
    public const DOCUMENT_CODES = ['qid', 'passport', 'work_permit', 'health_card', 'driving_licence', 'health_certificate'];

    private int $cid;
    private User $user;

    /** @return array<string, mixed> */
    public function build(int $companyId, User $user): array
    {
        $this->cid = $companyId;
        $this->user = $user;
        $links = [];
        $any = fn (string ...$p) => collect($p)->contains(fn ($x) => $user->can($x));

        $out = [
            'headcount' => $any('view-hra-profiles', 'manage-hra-profiles') ? $this->headcount($links) : null,
            'document_types' => $any('view-hra-documents', 'manage-hra-documents') ? $this->documentTypes($links) : null,
            'leave_monitor' => $user->can('view-hra-leave') ? $this->leaveMonitor($links) : null,
            'pending_approvals' => $user->can('view-hra-approvals-all') ? $this->pendingApprovals($links) : null,
            'open_exits' => $user->can('view-hra-exit') ? $this->openExits($links) : null,
            'loans' => $user->can('view-hra-loans') ? $this->loans($links) : null,
            'passport_custody' => $user->can('manage-hra-passport-custody') ? $this->passportCustody($links) : null,
            'alerts_unread' => $this->alertsUnread(),
        ];
        $links['alerts_unread'] = ['route' => 'hra.alerts.index', 'query' => []];
        $links['approvals_mine'] = ['route' => 'hra.approvals.inbox', 'query' => []];
        // The older tiles (always shown on the HR home).
        $links['employees_total'] = ['route' => 'hra.employees.index', 'query' => []];
        foreach (HrEmployeeProfile::STATUSES as $s) {
            $links['by_status.' . $s] = ['route' => 'hra.employees.index', 'query' => ['status' => $s]];
        }
        foreach (['expired', 'expiring_30', 'expiring_60', 'expiring_90'] as $b) {
            $links['documents.' . $b] = ['route' => 'hra.documents.index', 'query' => ['status' => $b]];
        }
        $links['passports.not_in_safe'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'not_in_safe']];
        $links['passports.never_recorded'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'unknown']];
        $links['missing_core_documents'] = ['route' => 'hra.documents.missing', 'query' => []];

        return $out + [
            'links' => $links,
            'report_access' => ['view' => $user->can('view-hra-reports'), 'export' => $user->can('export-hra-reports')],
        ];
    }

    /** Employees of this company in the user's scope (alias e). */
    private function employees(): Builder
    {
        return EstablishmentScope::applyToEmployees(DB::table('employees as e')->where('e.created_by', $this->cid), $this->user, $this->cid, 'e');
    }

    private function headcount(array &$links): array
    {
        $out = array_fill_keys(HrEmployeeProfile::STATUSES, 0) + ['no_profile' => 0];
        $rows = $this->employees()->leftJoin('hra_employee_profiles as hp', 'hp.employee_id', '=', 'e.id')
            ->selectRaw('hp.status as status, count(*) as total')->groupBy('hp.status')->get();
        foreach ($rows as $r) {
            $out[$r->status ?? 'no_profile'] = (int) $r->total;
        }
        // Total = current staff only (people who left stay in the by-status counts so the list behind a tile still matches its number).
        $out = ['total' => array_sum($out) - array_sum(array_intersect_key($out, array_flip(HrEmployeeProfile::FORMER)))] + $out;
        $links['headcount.total'] = ['route' => 'hra.employees.index', 'query' => []];
        foreach (HrEmployeeProfile::STATUSES as $s) {
            $links['headcount.' . $s] = ['route' => 'hra.employees.index', 'query' => ['status' => $s]];
        }

        return $out;
    }

    private function documentTypes(array &$links): array
    {
        $today = now()->startOfDay();
        $edge = fn (int $d) => $today->copy()->addDays($d)->toDateString();
        $types = HrDocumentType::forCompany($this->cid)->where('is_active', true)->whereIn('code', self::DOCUMENT_CODES)->get(['id', 'code', 'name_en', 'name_ar'])->keyBy('id');
        $rows = HrEmployeeProfile::whereCurrentStaff($this->employees())->join('hra_documents as d', function ($join) {
            $join->on('d.employee_id', '=', 'e.id')->where('d.created_by', '=', $this->cid);
        })->where('d.is_current', true)->whereNotNull('d.expiry_date')->whereIn('d.document_type_id', $types->keys())
            ->selectRaw('d.document_type_id as tid, '
                . 'sum(case when d.expiry_date < ? then 1 else 0 end) as expired, '
                . 'sum(case when d.expiry_date between ? and ? then 1 else 0 end) as b30, '
                . 'sum(case when d.expiry_date between ? and ? then 1 else 0 end) as b60, '
                . 'sum(case when d.expiry_date between ? and ? then 1 else 0 end) as b90',
                [$today->toDateString(), $today->toDateString(), $edge(30), $edge(31), $edge(60), $edge(61), $edge(90)])
            ->groupBy('d.document_type_id')->get()->keyBy('tid');

        $out = [];
        foreach (self::DOCUMENT_CODES as $code) {
            $type = $types->first(fn ($t) => $t->code === $code);
            if (!$type) {
                continue;
            }
            $r = $rows[$type->id] ?? null;
            $out[] = ['code' => $code, 'document_type_id' => (int) $type->id, 'name_en' => $type->name_en, 'name_ar' => $type->name_ar,
                'expired' => (int) ($r->expired ?? 0), 'expiring_30' => (int) ($r->b30 ?? 0), 'expiring_60' => (int) ($r->b60 ?? 0), 'expiring_90' => (int) ($r->b90 ?? 0)];
            foreach (['expired', 'expiring_30', 'expiring_60', 'expiring_90'] as $b) {
                $links["document_types.{$code}.{$b}"] = ['route' => 'hra.documents.index', 'query' => ['status' => $b, 'document_type_id' => (int) $type->id]];
            }
        }

        return $out;
    }

    private function leaveMonitor(array &$links): array
    {
        $today = now()->toDateString();
        $soon = now()->addDays(14)->toDateString();
        $r = $this->awayNow()->selectRaw('count(*) as away, '
            . 'sum(case when a.end_date >= ? and a.end_date <= ? then 1 else 0 end) as due, '
            . 'sum(case when a.end_date < ? then 1 else 0 end) as overdue', [$today, $soon, $today])->first();
        $links['leave_monitor.away_now'] = ['route' => 'hra.leave.on-leave', 'query' => []];
        $links['leave_monitor.due_back_14_days'] = ['route' => 'hra.leave.on-leave', 'query' => ['flag' => 'due_soon']];
        $links['leave_monitor.overdue_to_return'] = ['route' => 'hra.leave.on-leave', 'query' => ['flag' => 'overdue']];

        return ['away_now' => (int) ($r->away ?? 0), 'due_back_14_days' => (int) ($r->due ?? 0), 'overdue_to_return' => (int) ($r->overdue ?? 0)];
    }

    /** Approved leave that has started and the person is not recorded back (same rule as the On Leave page); aliases d, a, e. */
    private function awayNow(): Builder
    {
        return $this->employees()
            ->join('hra_leave_details as d', function ($join) {
                $join->on('d.employee_id', '=', 'e.id')->where('d.created_by', '=', $this->cid);
            })
            ->join('leave_applications as a', 'a.id', '=', 'd.leave_application_id')
            ->where('a.created_by', $this->cid)->where('d.state', 'approved')->whereNull('d.returned_at')
            ->whereNotIn('d.kind', LeaveRequestService::NO_REJOIN)->whereDate('a.start_date', '<=', now()->toDateString());
    }

    private function pendingApprovals(array &$links): array
    {
        $cid = $this->cid;
        $pending = fn () => $this->employees()->join('hra_approval_requests as r', function ($join) use ($cid) {
            $join->on('r.employee_id', '=', 'e.id')->where('r.created_by', '=', $cid);
        })->where('r.status', 'pending');

        $stat = $pending()->selectRaw('count(*) as total, min(coalesce(r.submitted_at, r.created_at)) as oldest')->first();
        $oldest = $stat?->oldest ? (int) \Carbon\Carbon::parse($stat->oldest)->startOfDay()->diffInDays(now()->startOfDay()) : null;

        $byForm = $pending()->join('hra_form_requests as f', function ($join) use ($cid) {
            $join->on('f.id', '=', 'r.subject_id')->where('r.subject_type', '=', 'form_request')->where('f.created_by', '=', $cid);
        })->join('hra_form_templates as t', 't.id', '=', 'f.template_id')
            ->selectRaw('t.code as template_code, t.name_en, t.name_ar, count(*) as c')->groupBy('t.code', 't.name_en', 't.name_ar')->get()
            ->map(fn ($r) => ['template_code' => $r->template_code, 'name_en' => $r->name_en, 'name_ar' => $r->name_ar, 'count' => (int) $r->c]);
        $byChain = $pending()->where('r.subject_type', '!=', 'form_request')
            ->leftJoin('hra_approval_chains as c', function ($join) use ($cid) {
                $join->on('c.code', '=', 'r.chain_code')->where('c.created_by', '=', $cid);
            })->selectRaw('r.chain_code as template_code, c.name_en, c.name_ar, count(*) as c')->groupBy('r.chain_code', 'c.name_en', 'c.name_ar')->get()
            ->map(fn ($r) => ['template_code' => $r->template_code, 'name_en' => $r->name_en ?? $r->template_code, 'name_ar' => $r->name_ar, 'count' => (int) $r->c]);

        $byApprover = $this->employees()->join('hra_approval_requests as r', function ($join) use ($cid) {
            $join->on('r.employee_id', '=', 'e.id')->where('r.created_by', '=', $cid);
        })->join('hra_approval_request_steps as s', function ($join) {
            $join->on('s.approval_request_id', '=', 'r.id')->whereColumn('s.round', 'r.round');
        })->join('hra_approval_step_assignees as a', 'a.request_step_id', '=', 's.id')->join('users as u', 'u.id', '=', 'a.user_id')
            ->where('r.status', 'pending')->where('s.status', 'pending')
            ->selectRaw('u.id as uid, u.name as user_name, count(distinct r.id) as c')->groupBy('u.id', 'u.name')->orderByDesc('c')->orderBy('u.name')->limit(10)->get()
            ->map(fn ($r) => ['user_id' => (int) $r->uid, 'user_name' => $r->user_name, 'count' => (int) $r->c]);

        $links['pending_approvals.total'] = ['route' => 'hra.approvals.requests', 'query' => ['status' => 'pending']];
        $links['pending_approvals.oldest_days'] = ['route' => 'hra.approvals.requests', 'query' => ['status' => 'pending']];
        foreach ($byForm->concat($byChain) as $row) {
            $links['pending_approvals.by_form.' . $row['template_code']] = ['route' => 'hra.approvals.requests', 'query' => ['status' => 'pending']];
        }

        return [
            'total' => (int) ($stat->total ?? 0),
            'by_form' => $byForm->concat($byChain)->sortByDesc('count')->values()->all(),
            'by_approver' => $byApprover->all(),
            'oldest_days' => $oldest,
            'mine' => app(ApprovalEngine::class)->pendingCountFor($this->user),
        ];
    }

    private function openExits(array &$links): array
    {
        $cid = $this->cid;
        $open = fn () => $this->employees()->join('hra_exit_cases as c', function ($join) use ($cid) {
            $join->on('c.employee_id', '=', 'e.id')->where('c.created_by', '=', $cid);
        })->whereIn('c.status', HrExitCase::OPEN_STATUSES);
        $overdue = $open()->whereExists(function ($w) {
            $w->selectRaw('1')->from('hra_exit_tasks as t')->whereColumn('t.exit_case_id', 'c.id')->where('t.status', 'open')->where('t.due_date', '<', now()->toDateString());
        })->count();
        $links['open_exits.open'] = ['route' => 'hra.exits.index', 'query' => []];
        $links['open_exits.clearance_overdue'] = ['route' => 'hra.exits.index', 'query' => ['overdue' => 1]];

        return ['open' => (int) $open()->count(), 'clearance_overdue' => (int) $overdue];
    }

    private function loans(array &$links): array
    {
        $cid = $this->cid;
        $openLoans = fn () => $this->employees()->join('hra_loans as l', function ($join) use ($cid) {
            $join->on('l.employee_id', '=', 'e.id')->where('l.created_by', '=', $cid);
        })->where(fn ($q) => $q->where('l.status', 'active')->orWhere(fn ($w) => $w->where('l.status', 'settled_early')->where('l.balance', '>', 0)));
        $stat = $openLoans()->selectRaw('count(*) as c, coalesce(sum(l.balance), 0) as balance')->first();
        $due = $openLoans()->join('hra_loan_instalments as i', 'i.loan_id', '=', 'l.id')->whereIn('i.status', HrLoanInstalment::UNPAID)
            ->whereBetween('i.due_month', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])->count();
        $links['loans.open_count'] = ['route' => 'hra.loans.index', 'query' => ['status' => 'active']];
        $links['loans.balance_outstanding'] = ['route' => 'hra.loans.index', 'query' => ['status' => 'active']];
        $links['loans.instalments_due_this_month'] = ['route' => 'hra.loans.index', 'query' => ['status' => 'active']];

        return [
            'open_count' => (int) $stat->c,
            'balance_outstanding' => SensitiveDataMasker::canView($this->user) ? round((float) $stat->balance, 2) : SensitiveDataMasker::mask(round((float) $stat->balance, 2)),
            'instalments_due_this_month' => (int) $due,
            'masked' => !SensitiveDataMasker::canView($this->user),
        ];
    }

    private function passportCustody(array &$links): array
    {
        $latest = (new PassportCustodyController())->latestQuery();
        $r = (clone $latest)->selectRaw("sum(case when m.holder = 'hr_safe' then 1 else 0 end) as hr, sum(case when m.holder = 'employee' then 1 else 0 end) as emp, "
            . "sum(case when m.holder in ('pro','embassy','sponsor','other') then 1 else 0 end) as others, sum(case when m.id is null then 1 else 0 end) as never")->first();
        $abroad = $this->awayNow()->whereNotNull('d.destination_country')->where('d.destination_country', '!=', '')->distinct()->count('e.id');

        $links['passport_custody.with_hr'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'hr_safe']];
        $links['passport_custody.with_employee'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'employee']];
        $links['passport_custody.out_of_country'] = ['route' => 'hra.leave.on-leave', 'query' => []];
        $links['passport_custody.with_others'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'not_in_safe']];
        $links['passport_custody.never_recorded'] = ['route' => 'hra.passport.index', 'query' => ['holder' => 'unknown']];

        return [
            'with_hr' => (int) ($r->hr ?? 0), 'with_employee' => (int) ($r->emp ?? 0), 'out_of_country' => (int) $abroad,
            'with_others' => (int) ($r->others ?? 0), 'never_recorded' => (int) ($r->never ?? 0),
        ];
    }

    /** Unread alerts addressed to me (document alerts and work alerts). */
    public function alertsUnread(): int
    {
        $docs = DB::table('hra_document_alerts')->where('created_by', $this->cid)->where('recipient_user_id', $this->user->id)->whereNull('read_at')->count();
        $work = DB::table('hra_work_alerts')->where('created_by', $this->cid)->where('recipient_user_id', $this->user->id)->whereNull('read_at')->count();

        return (int) ($docs + $work);
    }
}
