<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Part C stage C3 (PROVISIONAL): who may post a bill that fails the three-way match while blocking is
 * switched on. Blocking itself is a company setting and stays off; this only adds the permission.
 */
return new class extends Migration
{
    private const NAME = 'override-three-way-match';

    public function up(): void
    {
        $permission = Permission::firstOrCreate(
            ['name' => self::NAME, 'guard_name' => 'web'],
            ['module' => 'goods-receipts', 'label' => 'Post a bill that fails the three-way match', 'add_on' => 'PurchaseOrder']
        );
        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        Permission::where('name', self::NAME)->delete();
    }
};
