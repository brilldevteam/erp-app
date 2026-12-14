<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bulk petty cash requests (Sithari's review #5).
 * - petty_cash_requests.is_bulk marks the new kind; old requests stay 0 and behave as before.
 * - petty_cash_requests.return_reason holds why accounts sent a request back for changes.
 * - petty_cash_expenses.request_line_id links each posted line; the unique index means a line
 *   can never be posted twice, even on a double click or a retry.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('petty_cash_requests', function (Blueprint $table) {
            if (!Schema::hasColumn('petty_cash_requests', 'is_bulk')) {
                $table->boolean('is_bulk')->default(false)->after('status');
            }
            if (!Schema::hasColumn('petty_cash_requests', 'return_reason')) {
                $table->text('return_reason')->nullable()->after('rejection_reason');
            }
        });

        Schema::table('petty_cash_expenses', function (Blueprint $table) {
            if (!Schema::hasColumn('petty_cash_expenses', 'request_line_id')) {
                $table->unsignedBigInteger('request_line_id')->nullable()->after('request_id');
                $table->unique('request_line_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('petty_cash_expenses', function (Blueprint $table) {
            if (Schema::hasColumn('petty_cash_expenses', 'request_line_id')) {
                $table->dropUnique(['request_line_id']);
                $table->dropColumn('request_line_id');
            }
        });

        Schema::table('petty_cash_requests', function (Blueprint $table) {
            foreach (['return_reason', 'is_bulk'] as $column) {
                if (Schema::hasColumn('petty_cash_requests', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
