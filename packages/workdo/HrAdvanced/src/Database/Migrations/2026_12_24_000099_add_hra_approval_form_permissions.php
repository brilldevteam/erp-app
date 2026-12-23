<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Release 3: companies that already run HR Advanced get the approval/form permissions (company role) and their
 * placeholder approval chains and settings on deploy. Frozen copy of the PermissionTableSeeder list; safe to run twice.
 * Form templates are seeded by the forms data migration (2026_12_25_000099), which runs after the form tables exist.
 * New companies get both through HrAdvancedUtility::defaultdata.
 */
return new class extends Migration
{
    /** Frozen copy of the Release 3 list in PermissionTableSeeder (a later release must not change what this migration grants). */
    private const PERMISSIONS = [
        ['name' => 'manage-hra-approval-chains', 'module' => 'hra-approvals', 'label' => 'Manage Approval Chains and Settings'],
        ['name' => 'view-hra-approvals-all', 'module' => 'hra-approvals', 'label' => 'View All Approval Requests'],
        ['name' => 'manage-hra-delegations', 'module' => 'hra-approvals', 'label' => 'Manage Delegations of Other Users'],
        ['name' => 'view-hra-forms', 'module' => 'hra-forms', 'label' => 'View HR Forms'],
        ['name' => 'create-hra-forms', 'module' => 'hra-forms', 'label' => 'Create HR Forms for Any Employee'],
        ['name' => 'request-own-hra-forms', 'module' => 'hra-forms', 'label' => 'Raise Own HR Forms'],
        ['name' => 'manage-hra-forms', 'module' => 'hra-forms', 'label' => 'Manage HR Forms (cancel, attach scans)'],
        ['name' => 'download-hra-forms', 'module' => 'hra-forms', 'label' => 'Download HR Forms (PDF, bulk)'],
        ['name' => 'manage-hra-form-templates', 'module' => 'hra-form-templates', 'label' => 'Edit Form Templates and Publish Revisions'],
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

        // Companies that already enabled HR Advanced (they have document types) get the placeholder chains and settings.
        if (Schema::hasTable('hra_document_types') && Schema::hasTable('hra_approval_chains')
            && class_exists(\Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder::class)) {
            foreach (DB::table('hra_document_types')->distinct()->pluck('created_by') as $companyId) {
                \Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder::seedForCompany((int) $companyId);
            }
        }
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
