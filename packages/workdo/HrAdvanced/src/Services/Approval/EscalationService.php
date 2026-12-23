<?php

namespace Workdo\HrAdvanced\Services\Approval;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrApprovalStepAssignee;
use Workdo\HrAdvanced\Models\HrSetting;
use Workdo\Hrm\Models\Employee;

/**
 * Reminders and escalations for pending steps past their due date (activated_at + N working days).
 * First overdue pass: reminder to the assignees, due date moves N working days on. Next overdue pass: the escalation target
 * is added to the assignees (step escalation user, else the company setting, else the approvers of the next position,
 * else the company owner). A step is reminded once and escalated once, so running the job twice changes nothing.
 */
class EscalationService
{
    public function __construct(private ApprovalEngine $engine)
    {
    }

    /** @return array{reminded: int, escalated: int} */
    public function run(?int $companyId = null, ?Carbon $now = null): array
    {
        $now ??= now();
        $result = ['reminded' => 0, 'escalated' => 0];
        $ids = HrApprovalRequestStep::query()->where('status', 'pending')->whereNotNull('due_at')->where('due_at', '<=', $now)
            ->when($companyId, fn ($q) => $q->where('created_by', $companyId))
            ->orderBy('id')->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $now, &$result) {
                $step = HrApprovalRequestStep::lockForUpdate()->find($id);
                if (!$step || $step->status !== 'pending' || !$step->due_at || $step->due_at->gt($now)) {
                    return;
                }
                $request = HrApprovalRequest::lockForUpdate()->find($step->approval_request_id);
                if (!$request || $request->status !== 'pending' || $step->round !== $request->round) {
                    return;
                }
                if ($step->reminded_at === null) {
                    $this->remind($request, $step, $now);
                    $result['reminded']++;
                } elseif ($step->escalated_at === null) {
                    $this->escalate($request, $step, $now);
                    $result['escalated']++;
                }
            });
        }

        return $result;
    }

    private function remind(HrApprovalRequest $request, HrApprovalRequestStep $step, Carbon $now): void
    {
        $cid = $request->created_by;
        $step->forceFill([
            'reminded_at' => $now,
            'due_at' => $this->engine->clock()->addWorkingDays($cid, $now, $this->engine->escalationDays($cid)),
        ])->save();
        $this->engine->recordAction($request, $step, 'remind', null);
        $this->engine->notify($request, $step, $this->engine->withDelegates($cid, $step->assignee_user_ids ?? []), 'reminder');
    }

    private function escalate(HrApprovalRequest $request, HrApprovalRequestStep $step, Carbon $now): void
    {
        $cid = $request->created_by;
        $employee = Employee::where('created_by', $cid)->find($request->employee_id);
        $targets = $this->targets($request, $step, $employee);
        $existing = $step->assignee_user_ids ?? [];
        foreach ($targets as $userId) {
            if (!in_array($userId, $existing, true)) {
                HrApprovalStepAssignee::createForCompany($cid, ['request_step_id' => $step->id, 'user_id' => $userId, 'source' => 'escalated']);
                $existing[] = $userId;
            }
        }
        $step->forceFill(['escalated_at' => $now, 'escalated_to_user_id' => $targets[0] ?? null, 'assignee_user_ids' => $existing])->save();
        $this->engine->recordAction($request, $step, 'escalate', null);
        $this->engine->notify($request, $step, $this->engine->withDelegates($cid, array_merge($targets, $step->assignee_user_ids ?? [])), 'escalated');
    }

    /** @return int[] */
    private function targets(HrApprovalRequest $request, HrApprovalRequestStep $step, ?Employee $employee): array
    {
        $cid = $request->created_by;
        $resolver = $this->engine->resolver();
        $employeeUser = $employee?->user_id ? (int) $employee->user_id : null;
        $requesterUser = $request->requester_user_id ? (int) $request->requester_user_id : null;
        $usable = function (array $ids) use ($resolver, $cid, $employeeUser, $requesterUser, $employee) {
            $ids = array_values(array_filter($resolver->activeUserIds($cid, $ids), fn ($id) => $id !== $employeeUser && $id !== $requesterUser));

            return $employee ? $resolver->inEstablishment($cid, $ids, $employee) : $ids;
        };

        if ($step->escalation_user_id && ($ids = $usable([(int) $step->escalation_user_id]))) {
            return $ids;
        }
        $setting = HrSetting::get($cid, HrSetting::ESCALATION_USER);
        if ($setting && is_numeric($setting) && ($ids = $usable([(int) $setting]))) {
            return $ids;
        }
        if ($employee) {
            $nextPosition = HrApprovalRequestStep::forCompany($cid)->where('approval_request_id', $request->id)->where('round', $request->round)
                ->where('status', 'waiting')->where('position', '>', $step->position)->min('position');
            if ($nextPosition !== null) {
                $ids = [];
                foreach (HrApprovalRequestStep::forCompany($cid)->where('approval_request_id', $request->id)->where('round', $request->round)
                    ->where('status', 'waiting')->where('position', $nextPosition)->get() as $next) {
                    $resolved = $resolver->resolve($cid, $next->approver_type, $next->approver_role_id, $next->approver_user_id, $employee, $requesterUser);
                    if (!$resolved['fallback']) {
                        $ids = array_merge($ids, $resolved['ids']);
                    }
                }
                if ($ids = $usable($ids)) {
                    return $ids;
                }
            }
        }

        return [$cid];
    }
}
