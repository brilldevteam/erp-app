<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_loan_instalments')) {
            Schema::create('hra_loan_instalments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loan_id')->constrained('hra_loans')->cascadeOnDelete();
                $table->unsignedSmallInteger('sequence');
                // First day of the month the instalment is deducted in.
                $table->date('due_month');
                $table->decimal('amount', 12, 2);
                // regular | early_settlement (the single instalment that carries the whole balance)
                $table->string('kind', 16)->default('regular');
                // scheduled (no payroll item yet) | posted (a pending payroll item exists) | paid (payroll used the item)
                // | skipped | written_off | settled | cancelled
                $table->string('status', 12)->default('scheduled');
                // The hra_payroll_items row handed to payroll. The item is never deleted, only cancelled.
                $table->foreignId('payroll_item_id')->nullable()->constrained('hra_payroll_items')->nullOnDelete();
                $table->dateTime('paid_at')->nullable();
                $table->string('skip_reason', 255)->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['loan_id', 'sequence'], 'hra_loan_instalments_seq_unique');
                $table->index(['loan_id', 'status', 'due_month'], 'hra_loan_instalments_loan_idx');
                $table->index(['created_by', 'status', 'due_month'], 'hra_loan_instalments_company_idx');
                $table->index('payroll_item_id', 'hra_loan_instalments_item_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_loan_instalments');
    }
};
