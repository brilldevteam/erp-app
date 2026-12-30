<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * WorkDo 8.7 moved the super admin's "Change Plan" action on the Users page to
 * "Upgrade Plan" and added "Admin Hub", gated on two new permissions. The 8.7
 * update never created them (and its seeder never grants view-upgrade-plan to
 * the super admin), so both buttons were hidden and plan assignment was refused.
 * Safe to run again: existing permissions and grants are left as they are.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'view-upgrade-plan', 'label' => 'View Upgrade Plan'],
        ['name' => 'view-admin-hub', 'label' => 'View Admin Hub'],
    ];

    public function up(): void
    {
        $permissions = collect(self::PERMISSIONS)->map(fn (array $permission) => Permission::firstOrCreate(
            ['name' => $permission['name'], 'guard_name' => 'web'],
            ['module' => 'users', 'label' => $permission['label'], 'add_on' => 'general']
        ));

        Role::where('name', 'superadmin')->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->givePermissionTo($permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permissions = Permission::whereIn('name', array_column(self::PERMISSIONS, 'name'))
            ->where('guard_name', 'web')->get();

        Role::where('name', 'superadmin')->where('guard_name', 'web')->get()
            ->each(fn (Role $role) => $role->revokePermissionTo($permissions));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
