<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_loan_events')) {
            // Append-only history of every loan change (the model refuses update and delete).
            Schema::create('hra_loan_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('loan_id')->constrained('hra_loans')->cascadeOnDelete();
                $table->foreignId('instalment_id')->nullable()->constrained('hra_loan_instalments')->nullOnDelete();
                // created | skip | reschedule | early_settle | write_off | moved_to_settlement | restored | settlement_closed
                // | payroll_posted | payroll_reversed | cancelled | import
                $table->string('action', 24);
                $table->decimal('amount', 12, 2)->nullable();
                $table->text('reason')->nullable();
                $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip', 45)->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();

                $table->index(['loan_id', 'id'], 'hra_loan_events_loan_idx');
                $table->index(['created_by', 'action', 'created_at'], 'hra_loan_events_company_idx');
                $table->index('instalment_id', 'hra_loan_events_instalment_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_loan_events');
    }
};
