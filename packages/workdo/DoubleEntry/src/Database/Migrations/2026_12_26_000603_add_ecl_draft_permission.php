<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Finance phase 2 D2b (PROVISIONAL): permission to create an expected credit loss provision draft. Rerunnable. */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(['name' => 'create-ecl-draft', 'guard_name' => 'web'],
            ['module' => 'reports', 'label' => 'Create expected credit loss provision drafts', 'add_on' => 'DoubleEntry']);
        $role = Role::where('name', 'company')->first();
        if ($role && !$role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'create-ecl-draft')->delete();
    }
};
