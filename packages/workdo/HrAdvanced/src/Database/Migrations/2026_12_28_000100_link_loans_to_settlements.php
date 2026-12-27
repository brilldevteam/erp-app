<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Payroll delete looks items up by payroll id; the table grows by one row per loan instalment per employee per month.
        if (Schema::hasTable('hra_payroll_items') && !Schema::hasIndex('hra_payroll_items', 'hra_payroll_items_payroll_idx')) {
            Schema::table('hra_payroll_items', fn (Blueprint $table) => $table->index(['created_by', 'payroll_id'], 'hra_payroll_items_payroll_idx'));
        }

        if (!Schema::hasTable('hra_loans') || !Schema::hasTable('hra_settlements') || !Schema::hasColumn('hra_loans', 'settlement_id')) {
            return;
        }
        // Clear ids that point nowhere, then add the key (a settlement that is deleted releases the loan link instead of leaving it dangling).
        DB::table('hra_loans')->whereNotNull('settlement_id')->whereNotIn('settlement_id', DB::table('hra_settlements')->select('id'))->update(['settlement_id' => null]);
        Schema::table('hra_loans', function (Blueprint $table) {
            $table->foreign('settlement_id', 'hra_loans_settlement_fk')->references('id')->on('hra_settlements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_loans')) {
            try {
                Schema::table('hra_loans', fn (Blueprint $table) => $table->dropForeign('hra_loans_settlement_fk'));
            } catch (\Throwable $e) {
                // already gone
            }
        }
    }
};
