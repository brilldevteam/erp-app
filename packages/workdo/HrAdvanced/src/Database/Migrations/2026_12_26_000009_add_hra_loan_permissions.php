<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Release 4 (Loans): companies that already run HR Advanced get the loan and money-settings permissions (company role) on deploy.
 * Frozen copy of the PermissionTableSeeder list (a later release must not change what this migration grants); safe to run twice.
 * New companies get them through HrAdvancedUtility::defaultdata / PermissionTableSeeder.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'view-hra-loans', 'module' => 'hra-loans', 'label' => 'View Loans'],
        ['name' => 'manage-hra-loans', 'module' => 'hra-loans', 'label' => 'Manage Loans (skip, reschedule, early settlement)'],
        ['name' => 'approve-hra-loan-adjustments', 'module' => 'hra-loans', 'label' => 'Approve Loan Write-offs and Adjustments'],
        ['name' => 'override-hra-loan-limits', 'module' => 'hra-loans', 'label' => 'Override Loan Limits at Approval'],
        ['name' => 'export-hra-loans', 'module' => 'hra-loans', 'label' => 'Export Loans'],
        ['name' => 'manage-hra-money-settings', 'module' => 'hra-money-settings', 'label' => 'Manage Loan, End-of-Service and Settlement Settings'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('roles')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $companyRole = Role::where('name', 'company')->first();

        foreach (self::PERMISSIONS as $data) {
            $permission = Permission::firstOrCreate(
                ['name' => $data['name'], 'guard_name' => 'web'],
                ['module' => $data['module'], 'label' => $data['label'], 'add_on' => 'HrAdvanced', 'created_at' => now(), 'updated_at' => now()]
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        Permission::whereIn('name', array_column(self::PERMISSIONS, 'name'))->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
