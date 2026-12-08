<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (Schema::hasTable('sales_retainer_payments')) {
            Schema::table('sales_retainer_payments', function (Blueprint $table) {
                $table->dropForeign(['bank_account_id']);
            });

            Schema::table('sales_retainer_payments', function (Blueprint $table) {
                $table->foreignId('bank_account_id')
                    ->nullable()
                    ->change();
            });

            Schema::table('sales_retainer_payments', function (Blueprint $table) {
                $table->foreign('bank_account_id')
                    ->references('id')
                    ->on('bank_accounts')
                    ->nullOnDelete();
            });
        }
    }
};
