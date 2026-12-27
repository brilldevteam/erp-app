<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // New money kinds (ticket_allowance, salary_adjustment_deduct = 24 characters) do not fit the original 20 characters.
        if (Schema::hasTable('hra_payroll_items') && Schema::hasColumn('hra_payroll_items', 'kind')) {
            Schema::table('hra_payroll_items', fn (Blueprint $table) => $table->string('kind', 40)->change());
        }
    }

    public function down(): void
    {
        // Not narrowed again: rows with a longer kind would be cut off.
    }
};
