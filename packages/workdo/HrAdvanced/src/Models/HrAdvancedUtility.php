<?php

namespace Workdo\HrAdvanced\Models;

use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Workdo\HrAdvanced\Database\Seeders\ApprovalChainSeeder;
use Workdo\HrAdvanced\Database\Seeders\DocumentTypeSeeder;
use Workdo\HrAdvanced\Database\Seeders\FormTemplateSeeder;
use Workdo\HrAdvanced\Database\Seeders\LeavePolicySeeder;

class HrAdvancedUtility
{
    /** Called when the module is enabled for a company: seeds that company's default data. */
    public static function defaultdata(int $company_id): void
    {
        if (Schema::hasTable('hra_document_types')) {
            DocumentTypeSeeder::seedForCompany($company_id);
        }
        if (Schema::hasTable('hra_leave_policies') && Schema::hasTable('leave_types')) {
            LeavePolicySeeder::seedForCompany($company_id);
        }
        // Release 3: placeholder approval chains first, then the 11 form templates (they name the chains).
        if (Schema::hasTable('hra_approval_chains') && class_exists(ApprovalChainSeeder::class)) {
            ApprovalChainSeeder::seedForCompany($company_id);
        }
        if (Schema::hasTable('hra_form_templates') && Schema::hasTable('hra_form_template_versions') && class_exists(FormTemplateSeeder::class)) {
            FormTemplateSeeder::seedForCompany($company_id);
        }
    }

    /**
     * Staff roles get no HR Advanced permission by default: the company chooses who sees HR data.
     * Company role gets everything.
     */
    public static function GivePermissionToRoles($role_id = null, $rolename = null): void
    {
        if ($rolename !== 'company') {
            return;
        }
        $role = Role::where('name', 'company')->where('id', $role_id)->first();
        if (!$role) {
            return;
        }
        foreach (Permission::where('add_on', 'HrAdvanced')->get() as $permission) {
            if (!$role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }
    }
}
