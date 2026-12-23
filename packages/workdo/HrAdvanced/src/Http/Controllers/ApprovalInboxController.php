<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;
use Workdo\HrAdvanced\Models\HrApprovalNotification;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Services\Approval\ApprovalEngine;

/**
 * Approval inbox: the steps waiting for the signed-in user (directly or as an active delegate). No permission is needed:
 * a user only ever sees the steps they may act on. The employee a request is about never sees it as a task (no self-approval).
 *
 * Person: {id, name}.   Summary: {title_en, title_ar, number|null, employee_name|null, employee_no|null, url|null, act_url|null, requires_signature: bool}
 * InboxRow: {step_id, approval_request_id, round, step_name_en, step_name_ar, kind (approve|checklist), form_section|null,
 *            step_status (pending|approved|rejected|returned), request_status (pending|approved|rejected|returned|cancelled),
 *            assigned_at|null (datetime), due_at|null, overdue (bool), escalated (bool), is_fallback (bool: "Approver not set: sent to the
 *            company account"), on_behalf_of: Person|null (acting for a delegator), acted_at|null, comment|null, summary: Summary}
 * Notification: {id, type (assigned|reminder|escalated|returned|approved|rejected), approval_request_id, request_step_id|null, read_at|null,
 *                created_at, title_en, title_ar, number|null}
 *
 * index GET hra.approvals.inbox (/hr-advanced/approvals) -> Inertia 'HrAdvanced/Approvals/Inbox'
 *   query: tab=todo|done (default todo), per_page
 *   props: tab: 'todo'|'done', rows: paginator<InboxRow> (todo: oldest first; done: steps this user acted on, newest first),
 *          counts: {todo: int, unread: int}, notifications: Notification[] (latest 20),
 *          has_stored_signature: bool (true only when the user saved a signature: enables one-tap approve),
 *          permissions: {view_all: bool, manage_chains: bool, manage_delegations: bool}
 *   One-tap approve: for a row with summary.act_url and has_stored_signature, the page POSTs {action: 'approve', use_stored_signature: 1}
 *   to summary.act_url (the subject's own endpoint, e.g. the form engine). Rows with requires_signature and no stored signature open summary.url.
 * markRead POST hra.approvals.notifications.read (/hr-advanced/approvals/notifications/read). Body: ids?: int[] (omit = all of mine). Redirects back.
 */
class ApprovalInboxController extends HrAdvancedController
{
    public function __construct(private ApprovalEngine $engine)
    {
    }

    public function index()
    {
        $user = Auth::user();
        $cid = $this->cid();
        $tab = request('tab') === 'done' ? 'done' : 'todo';
        $size = $this->paginationSize();
        $delegators = $this->engine->delegatorIds($user);

        if ($tab === 'todo') {
            $ids = $this->engine->actionableQuery($user)->select('s.id', 's.activated_at')->distinct()
                ->orderBy('s.activated_at')->orderBy('s.id')->get()->pluck('id')->map(fn ($v) => (int) $v)->unique()->values();
            $page = max(1, (int) request('page', 1));
            $paginator = new LengthAwarePaginator($ids->forPage($page, $size)->values(), $ids->count(), $size, $page, ['path' => request()->url(), 'query' => request()->query()]);
            $steps = HrApprovalRequestStep::forCompany($cid)->whereIn('id', $paginator->items())->get()->keyBy('id');
            $ordered = collect($paginator->items())->map(fn ($id) => $steps->get($id))->filter();
        } else {
            $paginator = HrApprovalRequestStep::forCompany($cid)->where('acted_by_user_id', $user->id)
                ->whereIn('status', ['approved', 'rejected', 'returned'])
                ->orderByDesc('acted_at')->orderByDesc('id')->paginate($size)->withQueryString();
            $ordered = collect($paginator->items());
        }

        $requests = HrApprovalRequest::forCompany($cid)->whereIn('id', $ordered->pluck('approval_request_id')->unique())->get()->keyBy('id');
        $rows = $ordered->map(function (HrApprovalRequestStep $s) use ($requests, $delegators, $user) {
            $request = $requests->get($s->approval_request_id);
            if (!$request) {
                return null;
            }
            $onBehalf = $s->on_behalf_of_user_id;
            if ($s->status === 'pending') {
                $assignees = array_map('intval', $s->assignee_user_ids ?? []);
                $onBehalf = in_array((int) $user->id, $assignees, true) ? null : (collect($delegators)->first(fn ($d) => in_array($d, $assignees, true)));
            }

            return [
                'step_id' => $s->id, 'approval_request_id' => $s->approval_request_id, 'round' => $s->round,
                'step_name_en' => $s->name_en, 'step_name_ar' => $s->name_ar, 'kind' => $s->kind, 'form_section' => $s->form_section,
                'step_status' => $s->status, 'request_status' => $request->status,
                'assigned_at' => $s->activated_at?->toDateTimeString(), 'due_at' => $s->due_at?->toDateTimeString(),
                'overdue' => $s->status === 'pending' && $s->due_at && $s->due_at->isPast(),
                'escalated' => $s->escalated_at !== null, 'is_fallback' => (bool) $s->is_fallback,
                'on_behalf_of' => $onBehalf ? ['id' => (int) $onBehalf, 'name' => \App\Models\User::where('id', $onBehalf)->value('name')] : null,
                'acted_at' => $s->acted_at?->toDateTimeString(), 'comment' => $s->comment,
                'summary' => $this->engine->summary($request),
            ];
        })->filter()->values();
        $paginator = $paginator instanceof LengthAwarePaginator && $tab === 'todo'
            ? new LengthAwarePaginator($rows, $paginator->total(), $paginator->perPage(), $paginator->currentPage(), ['path' => request()->url(), 'query' => request()->query()])
            : tap($paginator)->setCollection($rows);

        $notifications = HrApprovalNotification::forCompany($cid)->where('user_id', $user->id)->orderByDesc('id')->limit(20)->get();
        $notificationRequests = HrApprovalRequest::forCompany($cid)->whereIn('id', $notifications->pluck('approval_request_id')->unique())->get()->keyBy('id');

        return Inertia::render('HrAdvanced/Approvals/Inbox', [
            'tab' => $tab,
            'rows' => $paginator,
            'counts' => [
                'todo' => $this->engine->pendingCountFor($user),
                'unread' => HrApprovalNotification::forCompany($cid)->where('user_id', $user->id)->whereNull('read_at')->count(),
            ],
            'notifications' => $notifications->map(function (HrApprovalNotification $n) use ($notificationRequests) {
                $summary = ($r = $notificationRequests->get($n->approval_request_id)) ? $this->engine->summary($r) : null;

                return [
                    'id' => $n->id, 'type' => $n->type, 'approval_request_id' => $n->approval_request_id, 'request_step_id' => $n->request_step_id,
                    'read_at' => $n->read_at?->toDateTimeString(), 'created_at' => $n->created_at?->toDateTimeString(),
                    'title_en' => $summary['title_en'] ?? null, 'title_ar' => $summary['title_ar'] ?? null, 'number' => $summary['number'] ?? null,
                ];
            })->values(),
            'has_stored_signature' => $this->hasStoredSignature($user->id),
            'permissions' => [
                'view_all' => $this->can('view-hra-approvals-all'),
                'manage_chains' => $this->can('manage-hra-approval-chains'),
                'manage_delegations' => $this->can('manage-hra-delegations'),
            ],
        ]);
    }

    public function markRead()
    {
        $data = request()->validate(['ids' => ['nullable', 'array', 'max:200'], 'ids.*' => ['integer']]);
        HrApprovalNotification::forCompany($this->cid())->where('user_id', Auth::id())->whereNull('read_at')
            ->when(!empty($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return back();
    }

    /** The forms engine owns hra_user_signatures; until its table exists nobody has a stored signature. */
    private function hasStoredSignature(int $userId): bool
    {
        try {
            return Schema::hasTable('hra_user_signatures')
                && DB::table('hra_user_signatures')->where('created_by', $this->cid())->where('user_id', $userId)->exists();
        } catch (\Throwable) {
            return false;
        }
    }
}
