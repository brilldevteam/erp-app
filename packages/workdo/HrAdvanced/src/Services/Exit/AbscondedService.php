<?php

namespace Workdo\HrAdvanced\Services\Exit;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Workdo\Hrm\Models\Employee;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Models\HrExitEvent;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Money\MoneySettings;

/**
 * Absconded (left work without notice). HR marks it with a date and a reason: profile status Absconded, an exit case of type absconded
 * stays open with a task "Report to the authorities". Pay is frozen while the status is absconded (payroll asks frozenEmployeeIds).
 * Un-marking (the employee is found) needs a reason, restores the previous status and cancels the case; everything is on the case trail
 * and in the audit log (profile status changes are audited by the profile model).
 */
class AbscondedService
{
    public function __construct(private ExitCaseService $exits)
    {
    }

    public function isFrozen(int $companyId, int $employeeId): bool
    {
        return in_array($employeeId, $this->frozenEmployeeIds($companyId), true);
    }

    /** Hrm employees.id of everyone whose profile status is absconded. Never throws (empty when the tables are missing). */
    public function frozenEmployeeIds(int $companyId): array
    {
        try {
            if (!Schema::hasTable('hra_employee_profiles')) {
                return [];
            }

            return HrEmployeeProfile::forCompany($companyId)->where('status', 'absconded')->pluck('employee_id')->map(fn ($v) => (int) $v)->all();
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    public function mark(int $companyId, User $actor, Employee $employee, string $date, string $reason): HrExitCase
    {
        abort_unless((int) $employee->created_by === $companyId, 404);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }
        try {
            $day = Carbon::parse($date)->toDateString();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['date' => __('Enter a valid date.')]);
        }
        if ($day > now()->toDateString()) {
            throw ValidationException::withMessages(['date' => __('The date cannot be in the future.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $employee, $day, $reason) {
            Employee::where('created_by', $companyId)->whereKey($employee->id)->lockForUpdate()->first();
            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->first();
            if ($profile && in_array($profile->status, ['cancelled', 'transferred'], true)) {
                throw ValidationException::withMessages(['employee_id' => __('This employee has already left the company.')]);
            }
            if ($profile && $profile->status === 'absconded') {
                throw ValidationException::withMessages(['employee_id' => __('This employee is already marked as absconded.')]);
            }
            $before = $profile?->status ?? 'working';

            $case = HrExitCase::forCompany($companyId)->where('employee_id', $employee->id)->open()->lockForUpdate()->first();
            if (!$case) {
                $case = $this->exits->create($companyId, $actor, $employee, [
                    'exit_type' => 'absconded', 'request_date' => now()->toDateString(), 'last_working_day' => $day, 'reason' => $reason,
                ], false);
            }
            $case->forceFill([
                'exit_type' => 'absconded', 'absconded_on' => $day, 'absconded_reason' => mb_substr($reason, 0, 2000),
                'status' => $case->status === 'draft' ? 'clearance' : $case->status,
            ])->save();

            if ($profile) {
                $profile->update(['status' => 'absconded']);
            } else {
                HrEmployeeProfile::createForCompany($companyId, ['employee_id' => $employee->id, 'status' => 'absconded'], $actor->id);
            }
            $sla = (int) (MoneySettings::number($companyId, 'clearance_sla_days') ?? 3);
            $this->exits->ensureTask($case, $actor, 'authority_report', 'authority_report', __('Report to the authorities'), now()->addDays(max(0, $sla))->toDateString());
            ExitEventLogger::log($case, 'absconded', $actor, $reason, ['date' => $day, 'status_before' => $before]);
            AuditLogger::record('hra_exit_case', (int) $case->id, $companyId, (int) $employee->id, [
                'employee_status' => [$before, 'absconded'], 'absconded_on' => [null, $day], 'absconded_reason' => [null, mb_substr($reason, 0, 500)],
            ]);

            return $case->fresh();
        });
    }

    /** The employee is found: reason required; the previous status is restored and the absconded case is cancelled. */
    public function unmark(int $companyId, User $actor, Employee $employee, string $reason): ?HrExitCase
    {
        abort_unless((int) $employee->created_by === $companyId, 404);
        $reason = trim($reason);
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('A reason is required.')]);
        }

        return DB::transaction(function () use ($companyId, $actor, $employee, $reason) {
            Employee::where('created_by', $companyId)->whereKey($employee->id)->lockForUpdate()->first();
            $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->lockForUpdate()->first();
            if (!$profile || $profile->status !== 'absconded') {
                throw ValidationException::withMessages(['employee_id' => __('This employee is not marked as absconded.')]);
            }
            $case = HrExitCase::forCompany($companyId)->where('employee_id', $employee->id)->where('exit_type', 'absconded')->open()->lockForUpdate()->first();
            $before = 'working';
            if ($case) {
                $event = HrExitEvent::forCompany($companyId)->where('exit_case_id', $case->id)->where('action', 'absconded')->orderByDesc('id')->first();
                $candidate = $event?->meta['status_before'] ?? 'working';
                $before = in_array($candidate, ['working', 'on_leave', 'under_cancellation'], true) ? $candidate : 'working';
                ExitEventLogger::log($case, 'found', $actor, $reason);
                $this->exits->cancel($companyId, $actor, $case, 'Employee found: ' . $reason);
                $profile->refresh();
            }
            $restored = $before === 'under_cancellation' ? 'working' : $before;
            $profile->update(['status' => $restored]);
            AuditLogger::record('hra_exit_case', (int) ($case?->id ?? 0), $companyId, (int) $employee->id, [
                'employee_status' => ['absconded', $restored], 'found_reason' => [null, mb_substr($reason, 0, 500)],
            ]);

            return $case?->fresh();
        });
    }
}
