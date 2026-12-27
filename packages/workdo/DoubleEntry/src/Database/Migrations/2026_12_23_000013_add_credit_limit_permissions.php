<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S8 (PROVISIONAL): permissions for the customer credit limit preview, and a separate one to
 * change a customer's credit limit. Nothing warns, blocks a sale, changes an invoice or posts a journal.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-credit-limit-preview' => 'Manage Credit Limit Preview',
        'edit-customer-credit-limits' => 'Edit Customer Credit Limits',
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
