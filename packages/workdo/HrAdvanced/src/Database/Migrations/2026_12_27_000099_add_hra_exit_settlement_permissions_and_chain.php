<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Release 4 (exit and final settlement): companies that already run HR Advanced get the exit / settlement permissions (company role), the
 * placeholder approval chain `final_settlement` and the non-core document type `final_settlement` ("Final settlement" / المخالصة النهائية).
 * Frozen copy of the PermissionTableSeeder list. Safe to run twice. New companies get the chain through HrAdvancedUtility::defaultdata and the
 * document type the first time a settlement is filed.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        ['name' => 'view-hra-exit', 'module' => 'hra-exit', 'label' => 'View Exit Cases'],
        ['name' => 'manage-hra-exit', 'module' => 'hra-exit', 'label' => 'Manage Exit Cases (open, clearance, absconded, close)'],
        ['name' => 'view-hra-settlements', 'module' => 'hra-settlements', 'label' => 'View Final Settlements'],
        ['name' => 'manage-hra-settlements', 'module' => 'hra-settlements', 'label' => 'Manage Final Settlements (calculate, lines, submit)'],
        ['name' => 'approve-hra-settlements', 'module' => 'hra-settlements', 'label' => 'Approve or Reject Final Settlements'],
        ['name' => 'override-hra-settlement-eos', 'module' => 'hra-settlements', 'label' => 'Override the End-of-Service Amount'],
    ];

    public function up(): void
    {
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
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

        if (!Schema::hasTable('hra_document_types')) {
            return;
        }
        $companies = DB::table('hra_document_types')->distinct()->pluck('created_by');
        foreach ($companies as $companyId) {
            if (Schema::hasTable('hra_approval_chains') && class_exists(\Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder::class)) {
                \Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder::seedChainForCompany((int) $companyId, 'final_settlement');
            }
            $exists = DB::table('hra_document_types')->where('created_by', $companyId)->where('code', 'final_settlement')->exists();
            if (!$exists) {
                DB::table('hra_document_types')->insert([
                    'code' => 'final_settlement', 'name_en' => 'Final settlement', 'name_ar' => 'المخالصة النهائية', 'requires_number' => false, 'is_core' => false,
                    'alert_days' => json_encode([]), 'is_active' => true, 'creator_id' => $companyId, 'created_by' => $companyId, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** Rolls back the permissions only: the seeded chain and document type are company data and stay. */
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
