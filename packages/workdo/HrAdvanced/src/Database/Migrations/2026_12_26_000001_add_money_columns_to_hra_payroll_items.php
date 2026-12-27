<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_payroll_items') && !Schema::hasColumn('hra_payroll_items', 'amount')) {
            Schema::table('hra_payroll_items', function (Blueprint $table) {
                // Money items (loan instalments, settlement lines): amount is always positive, the kind says deduction or payment.
                // quantity stays 1 for them. Leave items keep amount NULL.
                $table->decimal('amount', 12, 2)->nullable()->after('quantity');
                $table->string('label', 120)->nullable()->after('amount');
                // What produced the item: loan_instalment | settlement_line (source_id = that row's id).
                $table->string('source_type', 30)->nullable()->after('label');
                $table->unsignedBigInteger('source_id')->nullable()->after('source_type');
                $table->index(['source_type', 'source_id'], 'hra_payroll_items_source_idx');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_payroll_items') && Schema::hasColumn('hra_payroll_items', 'amount')) {
            Schema::table('hra_payroll_items', function (Blueprint $table) {
                $table->dropIndex('hra_payroll_items_source_idx');
                $table->dropColumn(['amount', 'label', 'source_type', 'source_id']);
            });
        }
    }
};
