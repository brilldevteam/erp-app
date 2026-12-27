<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Approved spending of a closed month is corrected, not deleted: the spending stays in its month, the money goes back
 * to the fund of the correction date, and the fund shows it as a correction, not as negative spending.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('petty_cash_corrections')) {
            Schema::create('petty_cash_corrections', function (Blueprint $table) {
                $table->id();
                $table->foreignId('expense_id')->unique()->constrained('petty_cash_expenses')->cascadeOnDelete();
                $table->foreignId('pettycash_id')->constrained('petty_cashes');
                $table->decimal('amount', 10, 2);
                $table->date('correction_date');
                $table->string('reason', 1000);
                $table->foreignId('journal_entry_id')->nullable()->constrained('journal_entries')->nullOnDelete();
                $table->foreignId('user_id')->constrained('users');
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasColumn('petty_cashes', 'corrected_amount')) {
            Schema::table('petty_cashes', function (Blueprint $table) {
                $table->decimal('corrected_amount', 10, 2)->default(0)->after('added_amount');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('petty_cash_corrections');
        if (Schema::hasColumn('petty_cashes', 'corrected_amount')) {
            Schema::table('petty_cashes', fn (Blueprint $table) => $table->dropColumn('corrected_amount'));
        }
    }
};
