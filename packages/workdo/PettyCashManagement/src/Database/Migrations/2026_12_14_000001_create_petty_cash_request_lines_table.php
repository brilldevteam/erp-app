<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sithari's review #5: a bulk petty cash request holds several spending lines, each with its own
 * date, category, amount, supporting documents and (once approved) its own transaction number.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('petty_cash_request_lines')) {
            Schema::create('petty_cash_request_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('request_id')->index();
                $table->unsignedInteger('line_no');
                $table->date('date');
                $table->unsignedBigInteger('category_id')->index();
                $table->decimal('amount', 10, 2);
                $table->string('description', 500)->nullable();
                $table->string('transaction_number', 100)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->nullable()->index();
                $table->timestamps();

                $table->unique(['request_id', 'line_no']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('petty_cash_request_lines');
    }
};
