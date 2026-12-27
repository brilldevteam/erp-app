<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, item 38: a fixed asset can carry a cost centre, so depreciation can be
 * reported per cost centre. Optional; existing assets stay without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Never skipped silently: a missing table, or a column in another form, stops the migration.
        MigrationGuard::requireTable('assets');
        if (!MigrationGuard::expectColumn('assets', 'cost_centre_id', 'bigint unsigned YES -')) {
            Schema::table('assets', function (Blueprint $table) {
                $table->unsignedBigInteger('cost_centre_id')->nullable()->after('category_id')->index();
            });
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('assets', 'cost_centre_id');
        if (!Schema::hasTable('assets') || !Schema::hasColumn('assets', 'cost_centre_id')) {
            return;
        }
        Schema::table('assets', function (Blueprint $table) {
            $table->dropIndex(['cost_centre_id']);
            $table->dropColumn('cost_centre_id');
        });
    }
};
