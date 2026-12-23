<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_employee_profiles') && !Schema::hasColumn('hra_employee_profiles', 'probation_end_date')) {
            Schema::table('hra_employee_profiles', function (Blueprint $table) {
                // Optional: the date this employee's probation ends. When empty, the end is worked out from the joining date and the
                // company setting "probation_months" (no setting = no probation alert for this employee).
                $table->date('probation_end_date')->nullable()->after('last_contract_date');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_employee_profiles') && Schema::hasColumn('hra_employee_profiles', 'probation_end_date')) {
            Schema::table('hra_employee_profiles', function (Blueprint $table) {
                $table->dropColumn('probation_end_date');
            });
        }
    }
};
