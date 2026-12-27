<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, stage C4 (Shakir #25): one optional Responsible user per customer (Odoo), and monthly
 * collection targets per responsible user (our own design). Existing customers stay without a responsible user.
 * Rerunnable only when an existing table has exactly the expected columns; anything else stops the migration.
 */
return new class extends Migration
{
    private const TARGET_COLUMNS = ['id', 'created_by', 'user_id', 'month', 'amount', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (!MigrationGuard::expectColumn('customers', 'responsible_user_id', 'bigint unsigned YES -', 'users.id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->foreignId('responsible_user_id')->nullable()->after('customer_group')->constrained('users')->nullOnDelete();
            });
        }

        if (Schema::hasTable('collection_targets')) {
            $columns = Schema::getColumnListing('collection_targets');
            sort($columns);
            $expected = self::TARGET_COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('collection_targets exists with unexpected columns; check it before migrating.');
            }

            return;
        }

        Schema::create('collection_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('month', 7); // YYYY-MM
            $table->decimal('amount', 15, 2);
            $table->timestamps();
            $table->unique(['created_by', 'user_id', 'month'], 'collection_target_once');
        });
    }

    public function down(): void
    {
        MigrationGuard::refuseDropWithData('collection_targets');
        MigrationGuard::refuseDropWithData('customers', 'responsible_user_id');
        Schema::dropIfExists('collection_targets');
        if (Schema::hasColumn('customers', 'responsible_user_id')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropConstrainedForeignId('responsible_user_id');
            });
        }
    }
};
