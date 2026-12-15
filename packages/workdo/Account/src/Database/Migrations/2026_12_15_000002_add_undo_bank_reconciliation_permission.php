<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Undoing a completed bank reconciliation is a separate right. The company role gets it; staff roles are ticked by hand. */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'undo-bank-reconciliation', 'guard_name' => 'web'],
            ['module' => 'bank-transaction', 'label' => 'Undo Bank Reconciliation', 'add_on' => 'Account']
        );

        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'undo-bank-reconciliation')->delete();
    }
};
