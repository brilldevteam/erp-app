<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;
use Workdo\HrAdvanced\Services\SensitiveDataMasker;

/**
 * Approval monitor (all requests of the company, establishment scope applied) and the timeline JSON.
 *
 * Summary: {title_en, title_ar, number|null, employee_name|null, employee_no|null, url|null, act_url|null, requires_signature: bool}
 * MonitorRow: {id, chain_code, chain_name_en|null, chain_name_ar|null, subject_type, subject_id, status (pending|approved|rejected|returned|cancelled),
 *              round, employee: {id, employee_no, name}, requester_name|null, submitted_at|null, completed_at|null,
 *              current_steps: Array<{id, name_en, name_ar, due_at|null, overdue: bool, is_fallback: bool}> (pending steps of the round),
 *              overdue: bool, summary: Summary}
 *
 * index GET hra.approvals.requests (/hr-advanced/approvals/requests) -> Inertia 'HrAdvanced/Approvals/Requests'   needs view-hra-approvals-all
 *   query: status, chain_code, employee_id, q (employee name or number), overdue=1, sort=submitted_at|status|id, direction, per_page
 *   props: rows: paginator<MonitorRow>, filters: {status, chain_code, employee_id, q, overdue, per_page},
 *          options: {statuses: string[], chains: Array<{code, name_en, name_ar}>},
 *          summary: {pending: int, overdue: int, returned: int},
 *          permissions: {manage_chains: bool, manage_delegations: bool}
 * timeline GET hra.approvals.timeline ({approvalRequest}) (/hr-advanced/approvals/requests/{approvalRequest}/timeline) -> JSON
 *   Allowed for view-hra-approvals-all (in establishment scope), or anyone who is/was an assignee, delegate, actor, the requester or the employee.
 *   404 for another company's id, 403 otherwise.
 *   {request: {id, status, round, chain_code, subject_type, subject_id, submitted_at, completed_at},
 *    summary: Summary,
 *    rounds: Array<{round, steps: Array<{id, position, name_en, name_ar, kind, form_section|null,
 *            status (waiting|pending|approved|rejected|returned|skipped|cancelled), assignees: Array<{id, name}>,
 *            acted_by: {id,name}|null, on_behalf_of: {id,name}|null, acted_at|null, comment|null, is_fallback, due_at|null, overdue,
 *            reminded_at|null, escalated_at|null, escalated_to: {id,name}|null}>}>,
 *    actions: Array<{id, round, request_step_id|null, action (submit|approve|reject|return|resubmit|cancel|remind|escalate|skip),
 *            actor: {id,name}|null (null = system), on_behalf_of|null, comment|null, created_at}>}
 */
class ApprovalRequestController extends HrAdvancedController
{
    public function __construct(private ApprovalEngine $engine)
    {
    }

    public function index()
    {
        if (!$this->can('view-hra-approvals-all')) {
            return $this->denied();
        }
        $cid = $this->cid();
        $status = in_array(request('status'), HrApprovalRequest::STATUSES, true) ? request('status') : '';
        $chainCode = trim((string) request('chain_code', ''));
        $employeeId = is_numeric(request('employee_id')) ? (int) request('employee_id') : null;
        $q = trim((string) request('q', '')) ?: null;
        $overdueOnly = (bool) request('overdue');

        $overdueIds = fn () => HrApprovalRequestStep::forCompany($cid)->where('status', 'pending')->where('due_at', '<', now())->select('approval_request_id');
        $base = fn () => HrApprovalRequest::forCompany($cid)
            ->whereIn('hra_approval_requests.employee_id', $this->employeesQuery()->select('employees.id'));

        $query = $base()
            ->join('employees as e', 'e.id', '=', 'hra_approval_requests.employee_id')
            ->leftJoin('users as eu', 'eu.id', '=', 'e.user_id')
            ->leftJoin('users as ru', 'ru.id', '=', 'hra_approval_requests.requester_user_id')
            ->leftJoin('hra_approval_chains as c', 'c.id', '=', 'hra_approval_requests.chain_id')
            ->when($status, fn ($w) => $w->where('hra_approval_requests.status', $status))
            ->when($chainCode !== '', fn ($w) => $w->where('hra_approval_requests.chain_code', $chainCode))
            ->when($employeeId, fn ($w) => $w->where('hra_approval_requests.employee_id', $employeeId))
            ->when($overdueOnly, fn ($w) => $w->whereIn('hra_approval_requests.id', $overdueIds()))
            ->when($q, function ($w) use ($q) {
                $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
                $w->where(fn ($x) => $x->where('e.employee_id', 'like', $like)->orWhere('eu.name', 'like', $like));
            });
        $columns = ['submitted_at' => 'hra_approval_requests.submitted_at', 'status' => 'hra_approval_requests.status', 'id' => 'hra_approval_requests.id'];
        [$sort, $direction] = $this->sortBy(array_keys($columns), 'id');
        $page = $query->orderBy($columns[$sort], request('sort') ? $direction : 'desc')->orderByDesc('hra_approval_requests.id')
            ->select('hra_approval_requests.*', 'e.employee_id as employee_no', 'eu.name as employee_name', 'ru.name as requester_name', 'c.name_en as chain_name_en', 'c.name_ar as chain_name_ar')
            ->paginate($this->paginationSize())->withQueryString();

        $pending = HrApprovalRequestStep::forCompany($cid)->whereIn('approval_request_id', $page->pluck('id'))->where('status', 'pending')->orderBy('position')->orderBy('id')->get()->groupBy('approval_request_id');
        $page->setCollection($page->getCollection()->map(function ($r) use ($pending) {
            $steps = ($pending->get($r->id) ?? collect())->filter(fn ($s) => $s->round === (int) $r->round)->map(fn ($s) => [
                'id' => $s->id, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar, 'due_at' => $s->due_at?->toDateTimeString(),
                'overdue' => (bool) ($s->due_at && $s->due_at->isPast()), 'is_fallback' => (bool) $s->is_fallback,
            ])->values();

            return [
                'id' => $r->id, 'chain_code' => $r->chain_code, 'chain_name_en' => $r->chain_name_en, 'chain_name_ar' => $r->chain_name_ar,
                'subject_type' => $r->subject_type, 'subject_id' => $r->subject_id, 'status' => $r->status, 'round' => (int) $r->round,
                'employee' => ['id' => (int) $r->employee_id, 'employee_no' => $r->employee_no, 'name' => $r->employee_name],
                'requester_name' => $r->requester_name,
                'submitted_at' => $r->submitted_at ? substr((string) $r->submitted_at, 0, 19) : null,
                'completed_at' => $r->completed_at ? substr((string) $r->completed_at, 0, 19) : null,
                'current_steps' => $steps->all(), 'overdue' => $steps->contains('overdue', true),
                'summary' => $this->engine->summary(HrApprovalRequest::forCompany($r->created_by)->find($r->id)),
            ];
        }));

        return Inertia::render('HrAdvanced/Approvals/Requests', [
            'rows' => $page,
            'filters' => ['status' => $status, 'chain_code' => $chainCode, 'employee_id' => $employeeId, 'q' => $q ?? '', 'overdue' => $overdueOnly, 'per_page' => $this->paginationSize()],
            'options' => [
                'statuses' => HrApprovalRequest::STATUSES,
                'chains' => HrApprovalChain::forCompany($cid)->orderBy('name_en')->get(['code', 'name_en', 'name_ar'])->all(),
            ],
            'summary' => [
                'pending' => $base()->where('hra_approval_requests.status', 'pending')->count(),
                'overdue' => $base()->whereIn('hra_approval_requests.id', $overdueIds())->where('hra_approval_requests.status', 'pending')->count(),
                'returned' => $base()->where('hra_approval_requests.status', 'returned')->count(),
            ],
            'permissions' => ['manage_chains' => $this->can('manage-hra-approval-chains'), 'manage_delegations' => $this->can('manage-hra-delegations')],
        ]);
    }

    public function timeline(int $approvalRequest)
    {
        $request = HrApprovalRequest::forCompany($this->cid())->findOrFail($approvalRequest);
        abort_unless($this->mayView($request), 403);

        $timeline = $this->engine->timeline($request);
        if ($request->subject_type === 'form_request' && !$this->can('view-hra-sensitive-data')) {
            $form = DB::table('hra_form_requests')->where('created_by', $this->cid())->where('id', $request->subject_id)->value('data');
            if (SensitiveDataMasker::isSickForm($this->cid(), $form ? json_decode($form, true) : null)) {
                $timeline = SensitiveDataMasker::hideTimelineComments($timeline);
            }
        }

        return response()->json(['summary' => $this->engine->summary($request)] + $timeline);
    }

    private function mayView(HrApprovalRequest $request): bool
    {
        $user = Auth::user();
        $cid = $this->cid();
        if ($this->can('view-hra-approvals-all') && $this->employeesQuery()->where('employees.id', $request->employee_id)->exists()) {
            return true;
        }
        if ((int) $request->requester_user_id === (int) $user->id) {
            return true;
        }
        if ($request->employee()->where('user_id', $user->id)->exists()) {
            return true;
        }
        $people = array_merge([$user->id], $this->engine->delegatorIds($user));
        $stepIds = HrApprovalRequestStep::forCompany($cid)->where('approval_request_id', $request->id)->select('id');
        if (DB::table('hra_approval_step_assignees')->whereIn('request_step_id', $stepIds)->whereIn('user_id', $people)->exists()) {
            return true;
        }

        return DB::table('hra_approval_actions')->where('approval_request_id', $request->id)->where('created_by', $cid)
            ->where(fn ($q) => $q->where('actor_user_id', $user->id)->orWhere('on_behalf_of_user_id', $user->id))->exists();
    }
}
