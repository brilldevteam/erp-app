<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S7 (PROVISIONAL): permission for the read-only payroll-to-bank (WPS) reconciliation preview.
 * Its switch is a company setting. No WPS file is made, payroll is not changed and no payment is posted.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-wps-preview' => 'Manage WPS Reconciliation Preview',
    ];

    public function up(): void
    {
        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'reports', 'label' => $label, 'add_on' => 'DoubleEntry']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
