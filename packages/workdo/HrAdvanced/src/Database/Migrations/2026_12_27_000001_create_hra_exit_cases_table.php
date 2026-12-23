<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_exit_cases')) {
            return;
        }
        // One row per employee leaving the company. Ex-staff are never deleted: the case stays as the record of the exit.
        Schema::create('hra_exit_cases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            // resignation | termination | illness | contract_end_1y | contract_end_2y | absconded | death
            $table->string('exit_type', 20);
            // change_employer | cancel_and_leave
            $table->string('residence_outcome', 20)->nullable();
            $table->date('request_date');
            $table->date('last_working_day');
            $table->text('reason')->nullable();
            $table->string('destination', 150)->nullable();
            $table->foreignId('airport_id')->nullable()->constrained('hra_masters')->nullOnDelete();
            // draft | in_approval | clearance | settlement | closed | cancelled
            $table->string('status', 15)->default('draft');
            // 1 while the case is open (not closed / cancelled), NULL afterwards: the unique key allows ONE open case per employee.
            $table->boolean('is_open')->nullable()->default(true);
            $table->foreignId('cancellation_form_request_id')->nullable()->constrained('hra_form_requests')->nullOnDelete();
            $table->foreignId('clearance_form_request_id')->nullable()->constrained('hra_form_requests')->nullOnDelete();
            // Source records in the old HR module (no key: that module owns them).
            $table->unsignedBigInteger('resignation_id')->nullable();
            $table->unsignedBigInteger('termination_id')->nullable();
            $table->date('clearance_opens_on')->nullable();
            $table->date('absconded_on')->nullable();
            $table->text('absconded_reason')->nullable();
            $table->text('hr_notes')->nullable();
            // Work handover note (signed on paper): HR confirms it, optionally with the scan.
            $table->text('handover_note_text')->nullable();
            $table->string('handover_note_path')->nullable();
            $table->string('handover_note_name')->nullable();
            $table->dateTime('handover_note_signed_at')->nullable();
            $table->unsignedBigInteger('handover_note_signed_by')->nullable();
            // Close-out
            $table->text('settlement_waived_reason')->nullable();
            $table->text('clearance_override_reason')->nullable();
            $table->text('closed_note')->nullable();
            $table->dateTime('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            // cancelled | transferred
            $table->string('final_status', 12)->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'is_open'], 'hra_exit_cases_one_open_unique');
            $table->index(['created_by', 'status'], 'hra_exit_cases_company_status_idx');
            $table->index(['created_by', 'last_working_day'], 'hra_exit_cases_lwd_idx');
            $table->index(['created_by', 'resignation_id'], 'hra_exit_cases_resignation_idx');
            $table->index(['created_by', 'termination_id'], 'hra_exit_cases_termination_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_exit_cases');
    }
};
