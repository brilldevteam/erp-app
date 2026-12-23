<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Release 3: companies that already run HR Advanced get the 11 form templates (revision 1, placeholder format box).
 * New companies get them through HrAdvancedUtility::defaultdata. Idempotent: existing templates are never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_templates') || !Schema::hasTable('hra_form_template_versions') || !Schema::hasTable('hra_document_types')
            || !class_exists(\Workdo\HrAdvanced\Database\Seeders\FormTemplateSeeder::class)) {
            return;
        }
        // Companies that run HR Advanced: they have document types or (Release 3) approval chains.
        $companies = DB::table('hra_document_types')->distinct()->pluck('created_by');
        if (Schema::hasTable('hra_approval_chains')) {
            $companies = $companies->merge(DB::table('hra_approval_chains')->distinct()->pluck('created_by'))->unique();
        }
        foreach ($companies as $companyId) {
            \Workdo\HrAdvanced\Database\Seeders\FormTemplateSeeder::seedForCompany((int) $companyId);
        }
    }

    public function down(): void
    {
        // Templates are company data (versions and signed forms depend on them): nothing is removed on rollback.
    }
};
