<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Disposing an asset and undoing a disposal are separate rights. The company role gets both; staff roles are ticked by hand. */
return new class extends Migration
{
    private const PERMISSIONS = ['dispose-assets' => 'Dispose Assets', 'undo-asset-disposal' => 'Undo Asset Disposal'];

    public function up(): void
    {
        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'assets', 'label' => $label, 'add_on' => 'Assets']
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
