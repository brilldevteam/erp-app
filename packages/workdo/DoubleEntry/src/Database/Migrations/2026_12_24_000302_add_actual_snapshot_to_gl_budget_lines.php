<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, Planning stage B1b (Shakir #48): forecast versions.
 * A forecast month inside a closed accounting period holds the posted actual. actual_locked_at records when that
 * actual was copied, so a later change to the actual (after a month is reopened) is flagged, never silently applied.
 * Nullable, no default value for existing lines: budgets and open forecast months keep null.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('gl_budget_lines')) {
            throw new RuntimeException('Table gl_budget_lines is missing; run 2026_12_24_000301 first.');
        }
        if (MigrationGuard::expectColumn('gl_budget_lines', 'actual_locked_at', 'timestamp YES -')) {
            return;
        }
        Schema::table('gl_budget_lines', function (Blueprint $table) {
            $table->timestamp('actual_locked_at')->nullable()->after('amount');
        });
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('gl_budget_lines', 'actual_locked_at');
        if (Schema::hasTable('gl_budget_lines') && Schema::hasColumn('gl_budget_lines', 'actual_locked_at')) {
            Schema::table('gl_budget_lines', function (Blueprint $table) {
                $table->dropColumn('actual_locked_at');
            });
        }
    }
};
