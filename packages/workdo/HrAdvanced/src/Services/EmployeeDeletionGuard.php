<?php

namespace Workdo\HrAdvanced\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Workdo\Hrm\Models\Employee;

/**
 * Employees with HR history are never hard-deleted (decided 2026-12-21): ex-staff stay on file.
 * The old Hrm employee screen asks this guard before deleting and shows the message instead of a database error
 * or a silent cascade that would wipe the leave ledger, forms and signatures.
 *
 * Safe to call when HR Advanced tables are missing (returns null).
 */
class EmployeeDeletionGuard
{
    /** Message to show when the employee must not be deleted, or null when deleting is allowed. */
    public static function reason(Employee $employee): ?string
    {
        $id = (int) $employee->id;
        $companyId = (int) $employee->created_by;

        // Another company's employee: refuse without saying anything about its history (the old Hrm route has no tenant check).
        if (function_exists('creatorId') && auth()->check() && $companyId !== (int) creatorId()) {
            return __('Employee not found.');
        }

        $has = function (string $table) use ($id, $companyId): bool {
            return Schema::hasTable($table)
                && DB::table($table)->where('created_by', $companyId)->where('employee_id', $id)->exists();
        };

        if ($has('hra_leave_ledger') || $has('hra_leave_details')) {
            return __('This employee has leave history in HR Advanced and cannot be deleted. Set the status to Cancelled or Transferred in HR Advanced instead.');
        }
        if ($has('hra_form_requests') || $has('hra_approval_requests')) {
            return __('This employee has HR forms on file in HR Advanced and cannot be deleted. Set the status to Cancelled or Transferred in HR Advanced instead.');
        }

        if ($has('hra_loans')) {
            return __('This employee has loans on file in HR Advanced and cannot be deleted. Ex-staff stay on file.');
        }

        if ($has('hra_exit_cases')) {
            return __('This employee has an exit case in HR Advanced and cannot be deleted. Ex-staff stay on file.');
        }

        return null;
    }
}
