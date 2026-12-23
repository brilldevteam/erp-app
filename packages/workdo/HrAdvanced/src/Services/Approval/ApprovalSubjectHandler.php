<?php

namespace Workdo\HrAdvanced\Services\Approval;

use App\Models\User;
use Workdo\HrAdvanced\Models\HrApprovalRequest;
use Workdo\HrAdvanced\Models\HrApprovalRequestStep;

/**
 * What a subject (e.g. a form request) does when its approval moves. Registered with ApprovalEngine::registerSubject().
 * Every method runs INSIDE the engine's database transaction: an exception rolls the whole action back.
 */
interface ApprovalSubjectHandler
{
    /** One step was approved (also fires for the last step, before onApproved). $payload is what the caller passed to act(). */
    public function onStepApproved(HrApprovalRequest $r, HrApprovalRequestStep $step, User $actor, array $payload): void;

    /** The final step is done: post the result (ledger, payroll items, status, documents). */
    public function onApproved(HrApprovalRequest $r, User $actor, array $payload): void;

    public function onRejected(HrApprovalRequest $r, User $actor, string $comment): void;

    public function onReturned(HrApprovalRequest $r, User $actor, string $comment): void;

    public function onCancelled(HrApprovalRequest $r, User $actor, string $reason): void;

    /** @return array{title_en: string, title_ar: string, number: ?string, employee_name: ?string, employee_no: ?string, url: ?string, act_url: ?string, requires_signature: bool} */
    public function summary(HrApprovalRequest $r): array;
}
