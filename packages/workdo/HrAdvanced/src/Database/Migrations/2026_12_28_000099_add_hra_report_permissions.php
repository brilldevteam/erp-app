<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Release 4 (HR control center reports): companies that already run HR Advanced get the report permissions (company role) on deploy.
 * Frozen copy of the PermissionTableSeeder list; safe to run twice. New companies get them through PermissionTableSeeder.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'view-hra-reports', 'module' => 'hra-reports', 'label' => 'View HR Reports'],
        ['name' => 'export-hra-reports', 'module' => 'hra-reports', 'label' => 'Export HR Reports (Excel, CSV, PDF)'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $companyRole = Role::where('name', 'company')->first();

        foreach (self::PERMISSIONS as $data) {
            $permission = Permission::firstOrCreate(
                ['name' => $data['name'], 'guard_name' => 'web'],
                ['module' => $data['module'], 'label' => $data['label'], 'add_on' => 'HrAdvanced', 'created_at' => now(), 'updated_at' => now()]
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', array_column(self::PERMISSIONS, 'name'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
