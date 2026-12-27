<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Reading the audit trail is a separate right. The company role gets it; staff roles are ticked by hand. */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'view-audit-trail', 'guard_name' => 'web'],
            ['module' => 'reports', 'label' => 'View Audit Trail', 'add_on' => 'DoubleEntry']
        );

        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'view-audit-trail')->delete();
    }
};
