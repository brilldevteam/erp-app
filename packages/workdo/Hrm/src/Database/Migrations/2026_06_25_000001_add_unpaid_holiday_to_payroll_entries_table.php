<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payroll_entries', function (Blueprint $table) {
            if (!Schema::hasColumn('payroll_entries', 'unpaid_holiday_days')) {
                $table->decimal('unpaid_holiday_days', 5, 2)->default(0)->after('unpaid_leave_days');
            }
            if (!Schema::hasColumn('payroll_entries', 'unpaid_holiday_deduction')) {
                $table->decimal('unpaid_holiday_deduction', 10, 2)->default(0)->after('unpaid_leave_deduction');
            }
        });
    }

    public function down(): void
    {
        Schema::table('payroll_entries', function (Blueprint $table) {
            if (Schema::hasColumn('payroll_entries', 'unpaid_holiday_days')) {
                $table->dropColumn('unpaid_holiday_days');
            }
            if (Schema::hasColumn('payroll_entries', 'unpaid_holiday_deduction')) {
                $table->dropColumn('unpaid_holiday_deduction');
            }
        });
    }
};
