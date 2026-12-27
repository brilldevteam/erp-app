<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bank reconciliation: the balance on a bank statement against a cash account in the books.
 *
 * It is kept per ledger account, not per bank record, because two bank records can share one account.
 * The lines are the ledger lines seen on the statement. active_item_id is the ledger line id while its
 * reconciliation counts and empty after an undo; being unique, one ledger line can be cleared only once.
 * Amounts and journal numbers are saved as they were on that day, so a later change in the books shows up.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('bank_reconciliations')) {
            Schema::create('bank_reconciliations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('gl_account_id');
                $table->date('start_date');
                $table->date('statement_date');
                $table->decimal('statement_balance', 15, 2);
                $table->decimal('book_balance', 15, 2);
                $table->decimal('outstanding_deposits', 15, 2)->default(0);
                $table->decimal('outstanding_withdrawals', 15, 2)->default(0);
                $table->decimal('difference', 15, 2)->default(0);
                $table->string('difference_reason', 1000)->nullable();
                $table->string('notes', 1000)->nullable();
                $table->enum('status', ['completed', 'undone'])->default('completed');
                $table->timestamp('undone_at')->nullable();
                $table->unsignedBigInteger('undone_by')->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();

                $table->index(['created_by', 'gl_account_id', 'status', 'statement_date'], 'bank_reconciliations_lookup');
                $table->foreign('gl_account_id')->references('id')->on('chart_of_accounts')->cascadeOnDelete();
            });
        }

        if (!Schema::hasTable('bank_reconciliation_lines')) {
            Schema::create('bank_reconciliation_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('bank_reconciliation_id');
                $table->unsignedBigInteger('journal_entry_item_id')->index();
                $table->unsignedBigInteger('active_item_id')->nullable()->unique();
                $table->string('journal_number')->nullable();
                $table->date('journal_date')->nullable();
                $table->decimal('amount', 15, 2);

                $table->foreign('bank_reconciliation_id')->references('id')->on('bank_reconciliations')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_reconciliation_lines');
        Schema::dropIfExists('bank_reconciliations');
    }
};
