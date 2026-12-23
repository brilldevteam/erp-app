<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_loans')) {
            // One row per approved loan. Money: decimal(12,2). `balance` is a cached figure that LoanService recomputes inside a
            // transaction (approved - paid - written off - settled instalments); never edit it by hand.
            Schema::create('hra_loans', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // The loan form that produced this loan (NULL for imported history). Unique: one loan per form, so a second final-approval call is a no-op.
                $table->foreignId('form_request_id')->nullable()->unique('hra_loans_form_unique')->constrained('hra_form_requests')->nullOnDelete();
                $table->text('reason')->nullable();
                $table->decimal('requested_amount', 12, 2)->nullable();
                $table->decimal('approved_amount', 12, 2);
                $table->decimal('monthly_instalment', 12, 2);
                $table->unsignedSmallInteger('instalment_count');
                // First day of the month of the first instalment.
                $table->date('start_month');
                $table->date('approved_on')->nullable();
                $table->dateTime('consent_at')->nullable();
                // active | closed | written_off | settled_early | moved_to_settlement | cancelled
                $table->string('status', 20)->default('active');
                $table->decimal('balance', 12, 2)->default(0);
                $table->boolean('is_imported')->default(false);
                $table->dateTime('closed_at')->nullable();
                // hra_settlements.id while the balance is recovered through the final settlement (no FK: the exit tables are a separate part).
                $table->unsignedBigInteger('settlement_id')->nullable();
                $table->text('notes')->nullable();
                $table->text('approver_notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['created_by', 'status', 'employee_id'], 'hra_loans_company_status_idx');
                $table->index(['employee_id', 'status'], 'hra_loans_employee_idx');
                $table->index(['created_by', 'approved_on'], 'hra_loans_approved_idx');
                $table->index('settlement_id', 'hra_loans_settlement_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_loans');
    }
};
