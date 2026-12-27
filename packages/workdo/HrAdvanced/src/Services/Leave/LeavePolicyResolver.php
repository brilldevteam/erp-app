<?php

namespace Workdo\HrAdvanced\Services\Leave;

use Illuminate\Support\Collection;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Models\HrLeavePolicy;

/**
 * Finds the policy that applies to an employee for a leave kind. Most specific match wins:
 * grade + establishment, then establishment only, then grade only, then the company default (neither set).
 * A policy narrowed to a grade or establishment the employee does not have never matches.
 */
class LeavePolicyResolver
{
    /** Makes sure the company has its default policies (idempotent, cheap when they exist). */
    public function ensureDefaults(int $companyId): void
    {
        $have = HrLeavePolicy::forCompany($companyId)->whereNull('grade_id')->whereNull('establishment_id')->count();
        if ($have < count(HrLeavePolicy::KINDS)) {
            LeavePolicySeeder::seedForCompany($companyId);
        }
    }

    /** @return Collection<int, HrLeavePolicy> */
    public function all(int $companyId, bool $activeOnly = true): Collection
    {
        return HrLeavePolicy::forCompany($companyId)->when($activeOnly, fn ($q) => $q->where('is_active', true))->get();
    }

    public function resolve(int $companyId, string $kind, ?int $gradeId, ?int $establishmentId): ?HrLeavePolicy
    {
        return self::pick($this->all($companyId), $kind, $gradeId, $establishmentId);
    }

    public function forEmployee(int $companyId, int $employeeId, string $kind): ?HrLeavePolicy
    {
        $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employeeId)->first(['grade_id', 'establishment_id']);

        return $this->resolve($companyId, $kind, $profile?->grade_id, $profile?->establishment_id);
    }

    /** The default (company-wide) policy booked on this Hrm leave type, for events coming from the old Hrm screen. */
    public function kindForLeaveType(int $companyId, int $leaveTypeId): ?string
    {
        return HrLeavePolicy::forCompany($companyId)->where('leave_type_id', $leaveTypeId)->orderByRaw('(grade_id is null and establishment_id is null) desc')->value('kind');
    }

    /** In-memory pick for loops over many employees. */
    public static function pick(Collection $policies, string $kind, ?int $gradeId, ?int $establishmentId): ?HrLeavePolicy
    {
        $best = null;
        $bestScore = -1;
        foreach ($policies as $policy) {
            if ($policy->kind !== $kind) {
                continue;
            }
            if ($policy->grade_id !== null && (int) $policy->grade_id !== (int) $gradeId) {
                continue;
            }
            if ($policy->establishment_id !== null && (int) $policy->establishment_id !== (int) $establishmentId) {
                continue;
            }
            // grade + establishment (3) > establishment only (2) > grade only (1) > default (0)
            $score = ($policy->establishment_id !== null ? 2 : 0) + ($policy->grade_id !== null ? 1 : 0);
            if ($score > $bestScore) {
                $best = $policy;
                $bestScore = $score;
            }
        }

        return $best;
    }
}
