<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Manual discount at the POS (CEO decision, 2026-12-13): discount rules stay, and only staff whose role has
 * this permission can also type a discount on a sale line. The company role gets it; staff roles are ticked by hand.
 */
return new class extends Migration
{
    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => 'apply-pos-manual-discount', 'guard_name' => 'web'],
            ['module' => 'pos-discounts', 'label' => 'Give Manual Discount At Sale', 'add_on' => 'Pos']
        );

        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', 'apply-pos-manual-discount')->delete();
    }
};
