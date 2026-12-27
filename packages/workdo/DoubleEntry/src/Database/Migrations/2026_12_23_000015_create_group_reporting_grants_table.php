<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S10 (PROVISIONAL): read-only group reporting across companies.
 *
 * A company never sees another company's figures unless that other company has granted it access here.
 * created_by is the company that shares its figures (the grantor); grantee_company_id is the company that
 * may include them in its group report. Revoking keeps the row (revoked_at) for the audit trail.
 * No elimination or consolidation journal is created anywhere.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-group-reporting' => 'Manage Group Reporting Preview',
        // Sharing this company's figures with another company is a separate right, given to the company owner role
        // only; staff get it only when an administrator gives it to them on purpose.
        'share-group-reporting-figures' => 'Share Figures for Group Reporting',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('group_reporting_grants')) {
            Schema::create('group_reporting_grants', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('grantee_company_id')->index();
                $table->text('notes')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->index(['created_by', 'grantee_company_id']);
            });
        }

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
        Schema::dropIfExists('group_reporting_grants');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
