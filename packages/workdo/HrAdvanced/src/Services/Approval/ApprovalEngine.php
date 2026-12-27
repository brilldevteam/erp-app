<?php

namespace Workdo\HrAdvanced\Services\Approval;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Workdo\HrAdvanced\Models\HrApprovalAction;
use Workdo\HrAdvanced\Models\HrApprovalChain;
use Workdo\HrAdvanced\Models\HrApprovalDelegation;
use Workdo\HrAdvanced\Models\HrApprovalNotification;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrApprovalStepAssignee;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\Hrm\Models\Employee;

/**
 * Generic approval engine (subject-agnostic). A chain is snapshotted into request steps per round; steps with the same position
 * run in parallel; the next position opens when every step of the current one is approved. Every state change runs in one DB
 * transaction with row locks, and the subject handler is called inside it (an exception rolls the action back).
 *
 * Rules: the employee the request is about never acts on it; delegation is one hop and date-ranged; a return keeps the old
 * rounds and comments and a resubmit starts round + 1 from the CURRENT chain; the action log is append-only.
 * Errors: ValidationException (state / input), AuthorizationException (actor may not act), ModelNotFoundException (id of another company).
 */
class ApprovalEngine
{
    /** @var array<string, class-string<ApprovalSubjectHandler>> */
    private static array $subjects = [];

    public function __construct(
        private ApproverResolver $resolver,
        private ConditionEvaluator $conditions,
        private WorkingDayClock $clock,
    ) {
    }

    public static function registerSubject(string $subjectType, string $handlerClass): void
    {
        self::$subjects[$subjectType] = $handlerClass;
    }

    public static function hasSubject(string $subjectType): bool
    {
        return isset(self::$subjects[$subjectType]);
    }

    public function handler(string $subjectType): ApprovalSubjectHandler
    {
        if (!isset(self::$subjects[$subjectType])) {
            throw new \LogicException('No approval handler is registered for subject type ' . $subjectType);
        }

        return app(self::$subjects[$subjectType]);
    }

    // ------------------------------------------------------------------ start / act / resubmit / cancel

    public function start(int $companyId, string $chainCode, string $subjectType, int $subjectId, int $employeeId, User $requester, array $context = []): HrApprovalRequest
    {
        $this->assertCompany($companyId, $requester);

        return DB::transaction(function () use ($companyId, $chainCode, $subjectType, $subjectId, $employeeId, $requester, $context) {
            if (!self::hasSubject($subjectType)) {
                throw ValidationException::withMessages(['subject_type' => __('This request type cannot be approved yet.')]);
            }
            $chain = HrApprovalChain::forCompany($companyId)->where('code', $chainCode)->first();
            if (!$chain || !$chain->is_active) {
                throw ValidationException::withMessages(['chain' => __('This approval chain is not available.')]);
            }
            if (!$chain->steps()->exists()) {
                throw ValidationException::withMessages(['chain' => __('This approval chain has no steps.')]);
            }
            $employee = Employee::where('created_by', $companyId)->where('id', $employeeId)->first();
            if (!$employee) {
                throw ValidationException::withMessages(['employee_id' => __('Employee not found.')]);
            }
            if (HrApprovalRequest::forCompany($companyId)->where('subject_type', $subjectType)->where('subject_id', $subjectId)->exists()) {
                throw ValidationException::withMessages(['subject_id' => __('This request already has an approval.')]);
            }

            $request = HrApprovalRequest::createForCompany($companyId, [
                'chain_id' => $chain->id, 'chain_code' => $chain->code, 'subject_type' => $subjectType, 'subject_id' => $subjectId,
                'employee_id' => $employee->id, 'requester_user_id' => $requester->id, 'status' => 'pending', 'round' => 1,
                'current_position' => null, 'context' => $context, 'submitted_at' => now(),
            ], $requester->id);
            $this->snapshot($request, $chain, $requester);
            $this->recordAction($request, null, 'submit', $requester->id);
            $this->advance($request, $employee, $requester, []);

            return $request->fresh();
        });
    }

    /**
     * @param 'approve'|'reject'|'return' $action
     * @param array $payload passed to the subject handler (e.g. the signed section data)
     */
    public function act(int $companyId, User $actor, int $requestStepId, string $action, ?string $comment = null, array $payload = []): HrApprovalRequest
    {
        if (!in_array($action, ['approve', 'reject', 'return'], true)) {
            throw ValidationException::withMessages(['action' => __('Unknown action.')]);
        }
        $comment = $comment === null ? null : trim($comment);
        if (in_array($action, ['reject', 'return'], true) && ($comment === null || $comment === '')) {
            throw ValidationException::withMessages(['comment' => __('A comment is required.')]);
        }
        $this->assertCompany($companyId, $actor);

        return DB::transaction(function () use ($companyId, $actor, $requestStepId, $action, $comment, $payload) {
            $requestId = HrApprovalRequestStep::forCompany($companyId)->whereKey($requestStepId)->value('approval_request_id');
            if (!$requestId) {
                throw (new ModelNotFoundException())->setModel(HrApprovalRequestStep::class, [$requestStepId]);
            }
            $request = HrApprovalRequest::forCompany($companyId)->lockForUpdate()->findOrFail($requestId);
            $step = HrApprovalRequestStep::forCompany($companyId)->lockForUpdate()->findOrFail($requestStepId);
            if ($request->status !== 'pending' || $step->status !== 'pending' || $step->round !== $request->round) {
                throw ValidationException::withMessages(['step' => __('This step is no longer waiting for action.')]);
            }
            $employee = Employee::where('created_by', $companyId)->findOrFail($request->employee_id);
            $capacity = $this->capacity($actor, $step, $employee, $request);
            if (!$capacity['ok']) {
                throw new AuthorizationException($capacity['reason']);
            }
            $handler = $this->handler($request->subject_type);
            $onBehalf = $capacity['on_behalf_of'];

            $step->forceFill([
                'status' => ['approve' => 'approved', 'reject' => 'rejected', 'return' => 'returned'][$action],
                'acted_by_user_id' => $actor->id, 'on_behalf_of_user_id' => $onBehalf, 'acted_at' => now(), 'comment' => $comment,
            ])->save();
            $this->recordAction($request, $step, $action, $actor->id, $onBehalf, $comment);

            if ($action === 'approve') {
                $handler->onStepApproved($request, $step, $actor, $payload);
                $this->advance($request, $employee, $actor, $payload);

                return $request->fresh();
            }

            $this->closeOpenSteps($request, $step->id);
            $request->forceFill([
                'status' => $action === 'reject' ? 'rejected' : 'returned',
                'current_position' => null,
                'completed_at' => $action === 'reject' ? now() : null,
            ])->save();
            if ($action === 'reject') {
                $handler->onRejected($request, $actor, (string) $comment);
            } else {
                $handler->onReturned($request, $actor, (string) $comment);
            }
            $this->notify($request, null, [(int) $request->requester_user_id], $action === 'reject' ? 'rejected' : 'returned');

            return $request->fresh();
        });
    }

    /** Only from `returned`: round + 1, fresh step snapshot from the CURRENT chain, conditions re-evaluated. Old rounds and comments stay. */
    public function resubmit(int $companyId, User $actor, int $approvalRequestId, array $context = []): HrApprovalRequest
    {
        $this->assertCompany($companyId, $actor);

        return DB::transaction(function () use ($companyId, $actor, $approvalRequestId, $context) {
            $request = HrApprovalRequest::forCompany($companyId)->lockForUpdate()->findOrFail($approvalRequestId);
            if ($request->status !== 'returned') {
                throw ValidationException::withMessages(['status' => __('Only a returned request can be resubmitted.')]);
            }
            $chain = ($request->chain_id ? HrApprovalChain::forCompany($companyId)->find($request->chain_id) : null)
                ?? HrApprovalChain::forCompany($companyId)->where('code', $request->chain_code)->first();
            if (!$chain || !$chain->is_active || !$chain->steps()->exists()) {
                throw ValidationException::withMessages(['chain' => __('This approval chain is not available.')]);
            }
            $employee = Employee::where('created_by', $companyId)->findOrFail($request->employee_id);
            $request->forceFill([
                'status' => 'pending', 'round' => $request->round + 1, 'chain_id' => $chain->id, 'current_position' => null,
                'context' => array_merge($request->context ?? [], $context), 'completed_at' => null,
            ])->save();
            $this->snapshot($request, $chain, $actor);
            $this->recordAction($request, null, 'resubmit', $actor->id);
            $this->advance($request, $employee, $actor, []);

            return $request->fresh();
        });
    }

    public function cancel(int $companyId, User $actor, int $approvalRequestId, string $reason): HrApprovalRequest
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }
        $this->assertCompany($companyId, $actor);

        return DB::transaction(function () use ($companyId, $actor, $approvalRequestId, $reason) {
            $request = HrApprovalRequest::forCompany($companyId)->lockForUpdate()->findOrFail($approvalRequestId);
            if (!in_array($request->status, ['pending', 'returned'], true)) {
                throw ValidationException::withMessages(['status' => __('This request can no longer be cancelled.')]);
            }
            $handler = $this->handler($request->subject_type);
            $this->closeOpenSteps($request, null);
            $request->forceFill(['status' => 'cancelled', 'current_position' => null, 'completed_at' => now()])->save();
            $this->recordAction($request, null, 'cancel', $actor->id, null, $reason);
            $handler->onCancelled($request, $actor, $reason);

            return $request->fresh();
        });
    }

    // ------------------------------------------------------------------ who may act

    public function canAct(User $user, HrApprovalRequestStep $step): bool
    {
        $request = $step->approvalRequest()->first();
        if (!$request || $request->status !== 'pending' || $step->status !== 'pending' || $step->round !== $request->round) {
            return false;
        }
        $employee = Employee::where('created_by', $step->created_by)->find($request->employee_id);

        return $employee ? $this->capacity($user, $step, $employee, $request)['ok'] : false;
    }

    /** Pending steps of the current round this user may act on (directly or as an active delegate). */
    public function actionableStepsFor(User $user, HrApprovalRequest $request): Collection
    {
        if ($request->status !== 'pending') {
            return collect();
        }

        return HrApprovalRequestStep::forCompany($request->created_by)
            ->where('approval_request_id', $request->id)->where('round', $request->round)->where('status', 'pending')
            ->orderBy('position')->orderBy('id')->get()
            ->filter(fn (HrApprovalRequestStep $s) => $this->canAct($user, $s))->values();
    }

    /** Ids of users who handed their approvals to $user today (or on $on). One hop: their own delegations are not followed. */
    public function delegatorIds(User $user, ?Carbon $on = null): array
    {
        $day = ($on ?? now())->toDateString();

        return HrApprovalDelegation::forCompany(self::companyIdOf($user))
            ->where('delegate_user_id', $user->id)->where('is_active', true)
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)
            ->pluck('user_id')->map(fn ($v) => (int) $v)->all();
    }

    /** Number of steps waiting for this user (directly or via delegation), without the self-approval cases. */
    public function pendingCountFor(User $user): int
    {
        return (int) $this->actionableQuery($user)->distinct()->count('s.id');
    }

    /**
     * Query builder of pending request steps this user may act on (aliases: s = request step, a = assignee, r = request, e = employee).
     * Callers select/paginate `s.id` with distinct() (a user can match twice: directly and through a delegation).
     */
    public function actionableQuery(User $user)
    {
        $cid = self::companyIdOf($user);
        $ids = array_values(array_unique(array_merge([$user->id], $this->delegatorIds($user))));

        return DB::table('hra_approval_request_steps as s')
            ->join('hra_approval_step_assignees as a', 'a.request_step_id', '=', 's.id')
            ->join('hra_approval_requests as r', 'r.id', '=', 's.approval_request_id')
            ->join('employees as e', 'e.id', '=', 'r.employee_id')
            ->where('s.created_by', $cid)->where('s.status', 'pending')
            ->where('r.status', 'pending')->whereColumn('s.round', 'r.round')
            ->whereIn('a.user_id', $ids)
            ->where(fn ($q) => $q->whereNull('e.user_id')->orWhere('e.user_id', '!=', $user->id))
            // Segregation of duties: not the person who raised the request, except the company owner on a step with no approver set up.
            ->where(fn ($q) => $q->whereNull('r.requester_user_id')->orWhere('r.requester_user_id', '!=', $user->id)
                ->orWhere(fn ($w) => $w->where('s.is_fallback', true)->whereRaw('? = ?', [$user->id, $cid])));
    }

    /** @return array{ok: bool, on_behalf_of: ?int, reason: string} */
    private function capacity(User $user, HrApprovalRequestStep $step, Employee $employee, ?HrApprovalRequest $request = null): array
    {
        $no = fn (string $reason) => ['ok' => false, 'on_behalf_of' => null, 'reason' => $reason];
        if (self::companyIdOf($user) !== (int) $step->created_by) {
            return $no(__('Permission denied'));
        }
        if ($employee->user_id && (int) $employee->user_id === (int) $user->id) {
            return $no(__('You cannot approve your own request.'));
        }
        $request ??= $step->approvalRequest()->first();
        $requesterId = $request?->requester_user_id ? (int) $request->requester_user_id : null;
        // Segregation of duties: whoever raised the request never approves it (directly or as a delegate), except the company
        // owner on a step that has no approver set up (otherwise a company without approvers would be stuck).
        $mayBeRequester = fn (int $id) => $requesterId === null || $id !== $requesterId
            || ($step->is_fallback && $id === (int) $step->created_by);
        if (!$mayBeRequester((int) $user->id)) {
            return $no(__('You cannot approve a request you raised.'));
        }
        $assignees = HrApprovalStepAssignee::forCompany($step->created_by)->where('request_step_id', $step->id)->pluck('user_id')->map(fn ($v) => (int) $v)->all();
        if (in_array((int) $user->id, $assignees, true)) {
            return ['ok' => true, 'on_behalf_of' => null, 'reason' => ''];
        }
        foreach ($this->delegatorIds($user) as $delegator) {
            if (in_array($delegator, $assignees, true) && $mayBeRequester($delegator) && (!$employee->user_id || (int) $employee->user_id !== $delegator)) {
                return ['ok' => true, 'on_behalf_of' => $delegator, 'reason' => ''];
            }
        }

        return $no(__('You are not an approver of this step.'));
    }

    // ------------------------------------------------------------------ read models

    public function summary(HrApprovalRequest $request): array
    {
        $employee = Employee::with('user:id,name')->find($request->employee_id);
        $defaults = [
            'title_en' => ucfirst(str_replace('_', ' ', $request->subject_type)), 'title_ar' => ucfirst(str_replace('_', ' ', $request->subject_type)),
            'number' => null, 'employee_name' => $employee?->user?->name, 'employee_no' => $employee?->employee_id,
            'url' => null, 'act_url' => null, 'requires_signature' => false,
        ];
        if (!self::hasSubject($request->subject_type)) {
            return $defaults;
        }
        try {
            return array_merge($defaults, $this->handler($request->subject_type)->summary($request));
        } catch (\Throwable $e) {
            report($e);

            return $defaults;
        }
    }

    /** Rounds -> steps (+ the append-only log). */
    public function timeline(HrApprovalRequest $request): array
    {
        $steps = HrApprovalRequestStep::forCompany($request->created_by)->where('approval_request_id', $request->id)
            ->orderBy('round')->orderBy('position')->orderBy('id')->get();
        $actions = HrApprovalAction::forCompany($request->created_by)->where('approval_request_id', $request->id)->orderBy('id')->get();
        $userIds = collect();
        foreach ($steps as $s) {
            $userIds = $userIds->merge($s->assignee_user_ids ?? [])->push($s->acted_by_user_id, $s->on_behalf_of_user_id, $s->escalated_to_user_id);
        }
        foreach ($actions as $a) {
            $userIds->push($a->actor_user_id, $a->on_behalf_of_user_id);
        }
        $users = User::whereIn('id', $userIds->filter()->unique()->values())->pluck('name', 'id');
        $person = fn ($id) => $id ? ['id' => (int) $id, 'name' => $users[$id] ?? null] : null;
        $now = now();

        $rounds = [];
        foreach ($steps->groupBy('round') as $round => $group) {
            $rounds[] = [
                'round' => (int) $round,
                'steps' => $group->map(fn (HrApprovalRequestStep $s) => [
                    'id' => $s->id, 'position' => $s->position, 'name_en' => $s->name_en, 'name_ar' => $s->name_ar, 'kind' => $s->kind,
                    'form_section' => $s->form_section, 'status' => $s->status,
                    'assignees' => collect($s->assignee_user_ids ?? [])->map(fn ($id) => $person($id))->all(),
                    'acted_by' => $person($s->acted_by_user_id), 'on_behalf_of' => $person($s->on_behalf_of_user_id),
                    'acted_at' => $s->acted_at?->toDateTimeString(), 'comment' => $s->comment, 'is_fallback' => (bool) $s->is_fallback,
                    'due_at' => $s->due_at?->toDateTimeString(), 'overdue' => $s->status === 'pending' && $s->due_at && $s->due_at->lt($now),
                    'reminded_at' => $s->reminded_at?->toDateTimeString(), 'escalated_at' => $s->escalated_at?->toDateTimeString(),
                    'escalated_to' => $person($s->escalated_to_user_id),
                ])->values()->all(),
            ];
        }

        return [
            'request' => [
                'id' => $request->id, 'status' => $request->status, 'round' => $request->round, 'chain_code' => $request->chain_code,
                'subject_type' => $request->subject_type, 'subject_id' => $request->subject_id,
                'submitted_at' => $request->submitted_at?->toDateTimeString(), 'completed_at' => $request->completed_at?->toDateTimeString(),
            ],
            'rounds' => $rounds,
            'actions' => $actions->map(fn (HrApprovalAction $a) => [
                'id' => $a->id, 'round' => $a->round, 'request_step_id' => $a->request_step_id, 'action' => $a->action,
                'actor' => $person($a->actor_user_id), 'on_behalf_of' => $person($a->on_behalf_of_user_id),
                'comment' => $a->comment, 'created_at' => $a->created_at?->toDateTimeString(),
            ])->all(),
        ];
    }

    // ------------------------------------------------------------------ internals (also used by EscalationService)

    public static function companyIdOf(User $user): int
    {
        return in_array($user->type, ['company', 'superadmin'], true) ? (int) $user->id : (int) $user->created_by;
    }

    private function assertCompany(int $companyId, User $user): void
    {
        if (self::companyIdOf($user) !== $companyId) {
            throw new AuthorizationException(__('Permission denied'));
        }
    }

    public function escalationDays(int $companyId): int
    {
        return max(1, min(30, (int) HrSetting::get($companyId, HrSetting::ESCALATION_DAYS, 2)));
    }

    /** Copies the chain steps into request steps for the request's current round; conditions decide waiting vs skipped. */
    private function snapshot(HrApprovalRequest $request, HrApprovalChain $chain, User $actor): void
    {
        foreach ($chain->steps()->get() as $step) {
            $include = $this->conditions->passes($request->created_by, $step->condition, $request->context ?? []);
            $row = HrApprovalRequestStep::createForCompany($request->created_by, [
                'approval_request_id' => $request->id, 'round' => $request->round, 'step_id' => $step->id, 'position' => $step->position,
                'name_en' => $step->name_en, 'name_ar' => $step->name_ar, 'kind' => $step->kind, 'form_section' => $step->form_section,
                'approver_type' => $step->approver_type, 'approver_role_id' => $step->role_id, 'approver_user_id' => $step->user_id,
                'escalation_user_id' => $step->escalation_user_id, 'status' => $include ? 'waiting' : 'skipped',
            ], $actor->id);
            if (!$include) {
                $this->recordAction($request, $row, 'skip', $actor->id, null, 'Condition not met');
            }
        }
    }

    /** Opens the next position, or finishes the request when nothing is left. */
    private function advance(HrApprovalRequest $request, Employee $employee, User $actor, array $payload): void
    {
        $steps = HrApprovalRequestStep::forCompany($request->created_by)->where('approval_request_id', $request->id)->where('round', $request->round);
        if ((clone $steps)->where('status', 'pending')->exists()) {
            return;
        }
        $position = (clone $steps)->where('status', 'waiting')->min('position');
        if ($position === null) {
            $request->forceFill(['status' => 'approved', 'current_position' => null, 'completed_at' => now()])->save();
            $this->handler($request->subject_type)->onApproved($request, $actor, $payload);
            $this->notify($request, null, [(int) $request->requester_user_id], 'approved');

            return;
        }
        $request->forceFill(['current_position' => $position])->save();
        $dueDays = $this->escalationDays($request->created_by);
        foreach ((clone $steps)->where('status', 'waiting')->where('position', $position)->orderBy('id')->get() as $step) {
            $resolved = $this->resolver->resolve($request->created_by, $step->approver_type, $step->approver_role_id, $step->approver_user_id, $employee, (int) $request->requester_user_id ?: null);
            $now = now();
            $step->forceFill([
                'status' => 'pending', 'activated_at' => $now, 'due_at' => $this->clock->addWorkingDays($request->created_by, $now, $dueDays),
                'assignee_user_ids' => $resolved['ids'], 'is_fallback' => $resolved['fallback'],
            ])->save();
            foreach ($resolved['ids'] as $userId) {
                HrApprovalStepAssignee::createForCompany($request->created_by, ['request_step_id' => $step->id, 'user_id' => $userId, 'source' => 'resolved']);
            }
            $this->notify($request, $step, $this->withDelegates($request->created_by, $resolved['ids']), 'assigned');
        }
    }

    /** Waiting and pending steps of the current round stop (reject / return / cancel). */
    private function closeOpenSteps(HrApprovalRequest $request, ?int $exceptStepId): void
    {
        HrApprovalRequestStep::forCompany($request->created_by)->where('approval_request_id', $request->id)->where('round', $request->round)
            ->whereIn('status', ['waiting', 'pending'])
            ->when($exceptStepId, fn ($q) => $q->where('id', '!=', $exceptStepId))
            ->update(['status' => 'cancelled', 'updated_at' => now()]);
    }

    /** Assignees plus whoever holds an active delegation from one of them (so the delegate is told too). */
    public function withDelegates(int $companyId, array $userIds): array
    {
        $day = now()->toDateString();
        $delegates = HrApprovalDelegation::forCompany($companyId)->whereIn('user_id', $userIds)->where('is_active', true)
            ->where('starts_on', '<=', $day)->where('ends_on', '>=', $day)->pluck('delegate_user_id')->all();

        return array_values(array_unique(array_map('intval', array_merge($userIds, $delegates))));
    }

    public function recordAction(HrApprovalRequest $request, ?HrApprovalRequestStep $step, string $action, ?int $actorId, ?int $onBehalfOf = null, ?string $comment = null): HrApprovalAction
    {
        $http = !app()->runningInConsole() && $actorId !== null;

        return HrApprovalAction::createForCompany($request->created_by, [
            'approval_request_id' => $request->id, 'request_step_id' => $step?->id, 'round' => $step?->round ?? $request->round, 'action' => $action,
            'actor_user_id' => $actorId, 'on_behalf_of_user_id' => $onBehalfOf, 'comment' => $comment,
            'ip' => $http ? mb_substr((string) request()->ip(), 0, 45) : null,
            'user_agent' => $http ? mb_substr((string) request()->userAgent(), 0, 255) : null,
        ], $actorId);
    }

    public function notify(HrApprovalRequest $request, ?HrApprovalRequestStep $step, array $userIds, string $type): void
    {
        $mailKind = ['assigned' => 'approval_waiting', 'reminder' => 'approval_waiting', 'escalated' => 'approval_escalated'][$type] ?? null;
        $facts = null;
        foreach (array_unique(array_filter(array_map('intval', $userIds))) as $userId) {
            HrApprovalNotification::createForCompany($request->created_by, [
                'user_id' => $userId, 'approval_request_id' => $request->id, 'request_step_id' => $step?->id, 'type' => $type,
            ]);
            // E-mail copy of the in-app row (never throws, never blocks the approval; off unless HR switched it on).
            if ($mailKind && \Workdo\HrAdvanced\Services\Notifications\NotificationSettings::kindEnabled((int) $request->created_by, $mailKind)) {
                try {
                    $facts ??= $this->mailFacts($request);
                    \Workdo\HrAdvanced\Services\Notifications\EmailDelivery::notify((int) $request->created_by, $mailKind, $userId, $facts);
                } catch (\Throwable $e) {
                    // the in-app notification is already saved
                }
            }
        }
    }

    /** Name and number only (no amounts or form content) for the notification e-mail. */
    private function mailFacts(HrApprovalRequest $request): array
    {
        $summary = $this->summary($request);

        return [
            'employee_id' => $request->employee_id, 'number' => $summary['number'] ?? null, 'link' => route('hra.approvals.inbox'),
            'detail_en' => $summary['title_en'] ?? null, 'detail_ar' => $summary['title_ar'] ?? ($summary['title_en'] ?? null),
        ];
    }

    public function resolver(): ApproverResolver
    {
        return $this->resolver;
    }

    public function clock(): WorkingDayClock
    {
        return $this->clock;
    }
}
