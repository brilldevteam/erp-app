<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, item 26: an optional customer group (for example Retail or Government),
 * used to split Days Sales Outstanding. Existing customers stay without a group.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Run again: an existing column must be exactly this one, otherwise the migration stops.
        if (!MigrationGuard::expectColumn('customers', 'customer_group', 'varchar(100) YES -')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->string('customer_group', 100)->nullable()->after('payment_terms');
            });
        }
    }

    public function down(): void
    {
        MigrationGuard::refuseDropWithData('customers', 'customer_group');
        Schema::table('customers', function (Blueprint $table) {
            if (Schema::hasColumn('customers', 'customer_group')) {
                $table->dropColumn('customer_group');
            }
        });
    }
};
