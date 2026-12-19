<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Seeing, adding, changing and deleting cost centres are separate rights. The company role gets them; staff roles are ticked by hand. */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-cost-centres' => 'Manage Cost Centres',
        'create-cost-centres' => 'Create Cost Centres',
        'edit-cost-centres' => 'Edit Cost Centres',
        'delete-cost-centres' => 'Delete Cost Centres',
    ];

    public function up(): void
    {
        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'cost-centres', 'label' => $label, 'add_on' => 'Account']
            );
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
