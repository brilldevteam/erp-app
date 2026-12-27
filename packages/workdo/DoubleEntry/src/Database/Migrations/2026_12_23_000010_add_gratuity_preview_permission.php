<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S5 (PROVISIONAL): permission for the end-of-service gratuity preview. The formula is
 * company settings; nothing is posted, no payable is created and payroll is not changed.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-gratuity-preview' => 'Manage Gratuity Preview',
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
