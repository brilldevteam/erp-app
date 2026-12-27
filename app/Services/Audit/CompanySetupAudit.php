<?php

namespace App\Services\Audit;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Setting up a company or switching on a module adds many accounts, roles and permissions at once. All of it is saved
 * together with one "company_setup" record that says what was added, or nothing is.
 */
class CompanySetupAudit
{
    private const COUNTED = ['accounts' => 'chart_of_accounts', 'account_types' => 'account_types', 'product_categories' => 'product_service_categories'];

    public function __construct(private AuditTrail $audit) {}

    /** $values is extra information for the record. $actor is needed only when nobody is signed in, as in a queued job. */
    public function run(int $companyId, Closure $work, array $values = [], ?User $actor = null): mixed
    {
        $result = DB::transaction(function () use ($companyId, $work, $values, $actor) {
            [$counts, $roles] = $this->state($companyId);
            $result = $work();
            [$newCounts, $newRoles] = $this->state($companyId);

            $added = [];
            foreach ($newCounts as $name => $count) {
                $added[$name] = $count - $counts[$name];
            }
            $added['roles'] = array_keys(array_diff_key($newRoles, $roles));
            foreach ($newRoles as $role => $permissions) {
                $added['permissions'][$role] = array_values(array_diff($permissions, $roles[$role] ?? []));
            }
            $added['permissions'] = array_filter($added['permissions'] ?? []);

            if ($added = array_filter($added)) {
                $this->audit->summary('company_setup', $companyId, $companyId, User::whereKey($companyId)->value('name'), 'set_up', $added + $values, $actor);
            }

            return $result;
        });
        // Another request could have filled the cache with the old permissions before the work was final.
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $result;
    }

    /** The number of records in each table, and role => names of its permissions. */
    private function state(int $companyId): array
    {
        return [
            array_map(fn ($table) => DB::table($table)->where('created_by', $companyId)->count(), self::COUNTED),
            Role::where('created_by', $companyId)->with('permissions:id,name')->get()
                ->mapWithKeys(fn (Role $role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all(),
        ];
    }
}
