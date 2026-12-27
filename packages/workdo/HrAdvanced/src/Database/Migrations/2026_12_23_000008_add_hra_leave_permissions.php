<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;
use Workdo\HrAdvanced\Database\Seeders\PermissionTableSeeder;

/**
 * Companies that already run HR Advanced get the Release 2 permissions (company role) and their leave policy defaults on deploy.
 * Same permission list as PermissionTableSeeder (the single source); safe to run twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $companyRole = Role::where('name', 'company')->first();

        foreach (PermissionTableSeeder::leavePermissions() as $data) {
            $permission = Permission::firstOrCreate(
                ['name' => $data['name'], 'guard_name' => 'web'],
                ['module' => $data['module'], 'label' => $data['label'], 'add_on' => 'HrAdvanced', 'created_at' => now(), 'updated_at' => now()]
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Companies that already enabled HR Advanced (they have document types) get the 10 leave kinds + neutral policy defaults.
        if (Schema::hasTable('hra_document_types') && Schema::hasTable('hra_leave_policies') && Schema::hasTable('leave_types')) {
            $companies = \Illuminate\Support\Facades\DB::table('hra_document_types')->distinct()->pluck('created_by');
            foreach ($companies as $companyId) {
                LeavePolicySeeder::seedForCompany((int) $companyId);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', array_column(PermissionTableSeeder::leavePermissions(), 'name'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
