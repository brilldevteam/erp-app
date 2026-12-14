<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Posted manual journals are no longer deleted (CEO decision, 2026-12-13): they are reversed. The company role
 * gets the new permission; staff roles are ticked by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'reverse-journal-entries', 'guard_name' => 'web'],
            ['module' => 'journal-entries', 'label' => 'Reverse Journal Entries', 'add_on' => 'Account']
        );

        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'reverse-journal-entries')->delete();
    }
};
