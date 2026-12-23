<?php

namespace Workdo\HrAdvanced\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/** Restricts HR queries to the establishments a user is assigned to (hra_user_establishments). No rows = all. */
class EstablishmentScope
{
    /** Establishment ids the user is limited to, or null for "all". Only establishments of this company count. */
    public static function allowedIds(User $user, int $companyId): ?array
    {
        $ids = DB::table('hra_user_establishments as ue')
            ->join('hra_establishments as e', 'e.id', '=', 'ue.establishment_id')
            ->where('ue.user_id', $user->id)
            ->where('e.created_by', $companyId)
            ->pluck('ue.establishment_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return $ids === [] ? null : $ids;
    }

    /** For queries on hra_employee_profiles (or any table with an establishment column). */
    public static function apply(EloquentBuilder|QueryBuilder $query, User $user, int $companyId, string $column = 'establishment_id'): EloquentBuilder|QueryBuilder
    {
        $ids = self::allowedIds($user, $companyId);
        if ($ids !== null) {
            $query->whereIn($column, $ids);
        }
        return $query;
    }

    /** For queries on Hrm employees: only employees whose profile sits in an allowed establishment. */
    public static function applyToEmployees(EloquentBuilder|QueryBuilder $query, User $user, int $companyId, string $employeeTable = 'employees'): EloquentBuilder|QueryBuilder
    {
        $ids = self::allowedIds($user, $companyId);
        if ($ids !== null) {
            $query->whereExists(function ($sub) use ($ids, $employeeTable) {
                $sub->select(DB::raw(1))
                    ->from('hra_employee_profiles as hp')
                    ->whereColumn('hp.employee_id', "{$employeeTable}.id")
                    ->whereIn('hp.establishment_id', $ids);
            });
        }
        return $query;
    }

    /** True when the user may see this establishment (null id = unassigned, visible only to unrestricted users). */
    public static function allows(User $user, int $companyId, ?int $establishmentId): bool
    {
        $ids = self::allowedIds($user, $companyId);
        return $ids === null || ($establishmentId !== null && in_array($establishmentId, $ids, true));
    }
}
