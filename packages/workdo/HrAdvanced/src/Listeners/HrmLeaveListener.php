<?php

namespace Workdo\HrAdvanced\Listeners;

use Illuminate\Support\Facades\Log;
use Workdo\Hrm\Events\CreateLeaveApplication;
use Workdo\Hrm\Events\UpdateLeaveStatus;
use Workdo\HrAdvanced\Services\Leave\LeaveApprovalService;

/**
 * Leave booked or approved in the old Hrm screen still reaches the HR Advanced ledger (once, idempotent by leave application id).
 * Never throws into Hrm's flow: any failure is logged (class and ids only) and swallowed.
 */
class HrmLeaveListener
{
    public function __construct(private LeaveApprovalService $approvals)
    {
    }

    public function handleCreated(CreateLeaveApplication $event): void
    {
        $this->run($event->leaveapplication);
    }

    public function handleStatus(UpdateLeaveStatus $event): void
    {
        $this->run($event->leaveapplication);
    }

    private function run($application): void
    {
        try {
            if (!$application || !$application->created_by || !\Illuminate\Support\Facades\Schema::hasTable('hra_leave_details')) {
                return;
            }
            $this->approvals->syncFromHrm($application->fresh() ?? $application);
        } catch (\Throwable $e) {
            Log::warning('HR Advanced leave sync from Hrm failed', ['exception' => get_class($e), 'leave_application' => $application->id ?? null]);
        }
    }
}
