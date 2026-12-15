<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Creates the BOQ, claims and variation permissions and gives them to the company role (same list as the seeder). Safe to run twice. */
return new class extends Migration
{
    public function up(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('permissions')) {
            return;
        }
        $company = Role::where('name', 'company')->first();
        foreach (\Workdo\Taskly\Support\BoqPermissions::all() as $perm) {
            $p = Permission::firstOrCreate(
                ['name' => $perm['name'], 'guard_name' => 'web'],
                ['module' => $perm['module'], 'label' => $perm['label'], 'add_on' => 'Taskly']
            );
            if ($company && !$company->hasPermissionTo($p)) {
                $company->givePermissionTo($p);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::whereIn('name', array_column(\Workdo\Taskly\Support\BoqPermissions::all(), 'name'))->delete();
    }
};
