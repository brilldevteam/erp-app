<?php

namespace Workdo\HrAdvanced\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Used by the old Hrm leave screen: a leave that belongs to an HR form still in approval must be decided through
 * that form's approval chain, not through the direct status update.
 */
class LeaveChainGuard
{
    /** Returns a user-facing message when the leave is locked by an approval chain, otherwise null. */
    public static function reason(int $companyId, int $leaveApplicationId): ?string
    {
        if (!Schema::hasTable('hra_form_requests')) {
            return null;
        }
        $inChain = DB::table('hra_form_requests')->where('created_by', $companyId)
            ->where('leave_application_id', $leaveApplicationId)
            ->whereIn('status', ['submitted', 'in_approval'])->exists();

        return $inChain
            ? __('This leave is part of an HR form that is in approval. It is decided through the form\'s approval chain.')
            : null;
    }
}
