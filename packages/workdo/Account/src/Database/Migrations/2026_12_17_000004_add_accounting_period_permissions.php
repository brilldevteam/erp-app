<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Seeing, closing and opening months are separate rights. The company role gets them; staff roles are ticked by hand. */
return new class extends Migration
{
    private const PERMISSIONS = [
        'view-accounting-periods' => 'View Period Closing',
        'close-accounting-periods' => 'Close Months',
        'reopen-accounting-periods' => 'Open Closed Months Again',
    ];

    public function up(): void
    {
        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'accounting-period', 'label' => $label, 'add_on' => 'Account']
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
