<?php

namespace Workdo\HrAdvanced\Services\Settlement;

use App\Models\User;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrSettlement;
use Workdo\HrAdvanced\Services\Approval\ApprovalSubjectHandler;
use Workdo\HrAdvanced\Services\Exit\ExitEventLogger;

/**
 * Approval subject handler for subject type "settlement" (registered in the service provider). Runs inside the approval engine's transaction.
 *
 * Final approval posts the settlement at once (payroll items, loans, PDF, document). A return unlocks the settlement for changes (resubmit
 * starts a new round). A rejection is final: the settlement is void and HR closes the case with the settlement waived, or cancels it.
 */
class SettlementApprovalHandler implements ApprovalSubjectHandler
{
    public function __construct(private SettlementService $settlements)
    {
    }

    public function onStepApproved(HrApprovalRequest $r, HrApprovalRequestStep $step, User $actor, array $payload): void
    {
        $this->log($this->settlement($r), 'settlement_step_approved', $actor, $step->name_en);
    }

    public function onApproved(HrApprovalRequest $r, User $actor, array $payload): void
    {
        $settlement = $this->settlement($r);
        $settlement->forceFill(['status' => 'approved', 'approved_at' => now()])->save();
        $this->log($settlement, 'settlement_approved', $actor);
        $this->settlements->post($settlement, $actor);
    }

    public function onRejected(HrApprovalRequest $r, User $actor, string $comment): void
    {
        $settlement = $this->settlement($r);
        $settlement->forceFill(['status' => 'void'])->save();
        $this->log($settlement, 'settlement_rejected', $actor, $comment);
    }

    public function onReturned(HrApprovalRequest $r, User $actor, string $comment): void
    {
        $settlement = $this->settlement($r);
        $settlement->forceFill(['status' => 'calculated'])->save();
        $this->log($settlement, 'settlement_returned', $actor, $comment);
    }

    public function onCancelled(HrApprovalRequest $r, User $actor, string $reason): void
    {
        $settlement = $this->settlement($r);
        // A settlement of a cancelled exit case is voided by the case; otherwise it just unlocks.
        if (!in_array($settlement->status, ['void', 'posted'], true)) {
            $settlement->forceFill(['status' => 'calculated'])->save();
        }
        $this->log($settlement, 'settlement_approval_cancelled', $actor, $reason);
    }

    public function summary(HrApprovalRequest $r): array
    {
        $settlement = HrSettlement::forCompany((int) $r->created_by)->find($r->subject_id);
        $employee = Employee::with('user:id,name')->find($r->employee_id);

        return [
            'title_en' => 'Final settlement', 'title_ar' => 'المخالصة النهائية', 'number' => $settlement ? SettlementService::numberOf($settlement) : null,
            'employee_name' => $employee?->user?->name, 'employee_no' => $employee?->employee_id,
            'url' => $settlement ? route('hra.settlements.show', $settlement->id) : null,
            // POST here with request_step_id, action (approve|reject|return), comment (required for reject and return). No signature is needed.
            'act_url' => $settlement ? route('hra.settlements.act', $settlement->id) : null,
            'requires_signature' => false,
        ];
    }

    private function settlement(HrApprovalRequest $r): HrSettlement
    {
        return HrSettlement::forCompany((int) $r->created_by)->lockForUpdate()->findOrFail((int) $r->subject_id);
    }

    private function log(HrSettlement $settlement, string $action, ?User $actor, ?string $note = null): void
    {
        $case = HrExitCase::forCompany((int) $settlement->created_by)->find($settlement->exit_case_id);
        if ($case) {
            ExitEventLogger::log($case, $action, $actor, $note, ['settlement_id' => $settlement->id]);
        }
    }
}
