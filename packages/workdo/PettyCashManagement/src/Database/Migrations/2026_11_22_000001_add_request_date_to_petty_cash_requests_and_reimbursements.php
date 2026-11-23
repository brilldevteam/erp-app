<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The date a petty cash request or reimbursement was asked for, chosen by the user.
     * Existing records keep the day they were entered.
     */
    public function up(): void
    {
        foreach (['petty_cash_requests', 'petty_cash_reimbursements'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'request_date')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->date('request_date')->nullable()->index();
                });
                DB::table($table)->whereNull('request_date')->update(['request_date' => DB::raw('DATE(created_at)')]);
            }
        }
    }

    public function down(): void
    {
        foreach (['petty_cash_requests', 'petty_cash_reimbursements'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'request_date')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropIndex(['request_date']);
                    $blueprint->dropColumn('request_date');
                });
            }
        }
    }
};
