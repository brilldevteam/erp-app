<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 D4b (PROVISIONAL): stock counts keep every user who submitted them (also across recounts), so a
 * submitter can never approve the same count when a separate approver is required. Nullable JSON list of user ids;
 * existing counts are untouched (their submitted_by still counts). The new "counting" status needs no schema change.
 * Rerunnable: an existing json or text column is kept; any other type stops the migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        MigrationGuard::requireTable('stock_counts');
        if (MigrationGuard::expectColumn('stock_counts', 'submitters', 'json YES -')) {
            return;
        }
        Schema::table('stock_counts', fn (Blueprint $table) => $table->json('submitters')->nullable()->after('submitted_at'));
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('stock_counts', 'submitters');
        if (Schema::hasColumn('stock_counts', 'submitters')) {
            Schema::table('stock_counts', fn (Blueprint $table) => $table->dropColumn('submitters'));
        }
    }
};
