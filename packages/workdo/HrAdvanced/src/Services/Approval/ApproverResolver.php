<?php

namespace Workdo\HrAdvanced\Services\Approval;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Workdo\HrAdvanced\Models\HrDepartmentHead;
use Workdo\HrAdvanced\Models\HrEmployeeProfile;
use Workdo\HrAdvanced\Services\EstablishmentScope;
use Workdo\Hrm\Models\Employee;

/**
 * Finds who may act on a step when it becomes pending. Never returns the employee the request is about nor the person who raised
 * the request (segregation of duties). Role approvers limited to other establishments than the employee's are dropped.
 * When nobody is found (role not set, no superior, no department head) the company owner is used and `fallback` is true.
 */
class ApproverResolver
{
    /** @return array{ids: int[], fallback: bool} */
    public function resolve(int $companyId, string $type, ?int $roleId, ?int $userId, Employee $employee, ?int $requesterUserId = null): array
    {
        $candidates = match ($type) {
            'role' => $this->roleUsers($companyId, $roleId, $employee),
            'direct_superior' => $this->superior($companyId, $employee),
            'department_head' => $this->departmentHead($companyId, $employee),
            'fixed_user' => $userId ? [$userId] : [],
            default => [],
        };
        $ids = array_values(array_filter(
            $this->activeUserIds($companyId, $candidates),
            fn (int $id) => $id !== (int) $employee->user_id && ($requesterUserId === null || $id !== $requesterUserId),
        ));
        if ($ids === []) {
            return ['ids' => [$companyId], 'fallback' => true];
        }

        return ['ids' => $ids, 'fallback' => false];
    }

    /** Active login users of the company (the owner and the users it created) among $ids. */
    public function activeUserIds(int $companyId, array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', array_filter($ids))));
        if ($ids === []) {
            return [];
        }

        return User::query()->whereIn('id', $ids)
            ->where(fn ($q) => $q->where('id', $companyId)->orWhere('created_by', $companyId))
            ->where('is_disable', 0)->where('is_enable_login', 1)
            ->orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    private function roleUsers(int $companyId, ?int $roleId, Employee $employee): array
    {
        if (!$roleId) {
            return [];
        }
        // Roles of this company only.
        if (!DB::table('roles')->where('id', $roleId)->where('created_by', $companyId)->exists()) {
            return [];
        }

        $ids = DB::table('model_has_roles')->where('role_id', $roleId)->where('model_type', (new User())->getMorphClass())->pluck('model_id')->all();

        return $this->inEstablishment($companyId, $ids, $employee);
    }

    /** Keeps the users whose establishment limits allow the employee's establishment (no limits, or an employee without establishment: all). */
    public function inEstablishment(int $companyId, array $userIds, Employee $employee): array
    {
        $establishmentId = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->value('establishment_id');
        if (!$establishmentId || $userIds === []) {
            return $userIds;
        }
        $users = User::whereIn('id', $userIds)->get();

        return $users->filter(fn (User $u) => EstablishmentScope::allows($u, $companyId, (int) $establishmentId))
            ->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
    }

    private function superior(int $companyId, Employee $employee): array
    {
        $profile = HrEmployeeProfile::forCompany($companyId)->where('employee_id', $employee->id)->first();
        if (!$profile || !$profile->superior_employee_id) {
            return [];
        }
        $userId = Employee::where('created_by', $companyId)->where('id', $profile->superior_employee_id)->value('user_id');

        return $userId ? [(int) $userId] : [];
    }

    private function departmentHead(int $companyId, Employee $employee): array
    {
        if (!$employee->department_id) {
            return [];
        }
        $userId = HrDepartmentHead::forCompany($companyId)->where('department_id', $employee->department_id)->value('user_id');

        return $userId ? [(int) $userId] : [];
    }
}
