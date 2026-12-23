<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_settlements') || !Schema::hasTable('hra_exit_cases')) {
            return;
        }
        // The final settlement of one exit case. Lines live in hra_settlement_lines; every total here is recomputed on the server from the lines.
        Schema::create('hra_settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exit_case_id')->constrained('hra_exit_cases')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            // draft | calculated | in_approval | approved | posted | void
            $table->string('status', 12)->default('draft');
            $table->date('as_of_date');
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('years_of_service', 8, 2)->default(0);
            $table->decimal('unpaid_days', 8, 2)->default(0);
            // Informational: payroll pays the salary itself.
            $table->decimal('salary_amount', 12, 2)->default(0);
            $table->decimal('leave_balance_days', 8, 2)->default(0);
            $table->decimal('leave_amount', 12, 2)->default(0);
            $table->decimal('eos_amount', 12, 2)->default(0);
            $table->decimal('eos_override_amount', 12, 2)->nullable();
            $table->text('eos_override_reason')->nullable();
            $table->unsignedBigInteger('eos_override_by')->nullable();
            $table->decimal('ticket_amount', 12, 2)->default(0);
            $table->decimal('additions_total', 12, 2)->default(0);
            $table->decimal('loan_balance', 12, 2)->default(0);
            $table->decimal('charges_total', 12, 2)->default(0);
            $table->decimal('deductions_total', 12, 2)->default(0);
            // Can be negative: the employee owes the company.
            $table->decimal('net_amount', 12, 2)->default(0);
            $table->json('calc_snapshot')->nullable();
            $table->unsignedBigInteger('approval_request_id')->nullable();
            $table->string('final_pdf_path')->nullable();
            $table->dateTime('calculated_at')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('approved_at')->nullable();
            $table->dateTime('posted_at')->nullable();
            $table->unsignedBigInteger('posted_by')->nullable();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique('exit_case_id', 'hra_settlements_case_unique');
            $table->index(['created_by', 'status'], 'hra_settlements_company_status_idx');
            $table->index('employee_id', 'hra_settlements_employee_idx');
            $table->index('approval_request_id', 'hra_settlements_approval_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_settlements');
    }
};
