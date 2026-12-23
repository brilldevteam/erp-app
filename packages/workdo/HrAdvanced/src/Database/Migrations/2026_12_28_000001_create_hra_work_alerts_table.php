<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_work_alerts')) {
            Schema::create('hra_work_alerts', function (Blueprint $table) {
                $table->id();
                // clearance_overdue | contract_end | loan_arrears | exit_clearance_due
                $table->string('kind', 24);
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // exit_task | document | loan_instalment ...: the record the alert is about (no foreign key: the source is of several kinds)
                $table->string('source_type', 24);
                $table->unsignedBigInteger('source_id');
                // hr | employee | superior | department_head
                $table->string('recipient_type', 16);
                $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
                // Which threshold of the source this is (overdue, d30, m2 ...): a source/threshold/recipient is alerted only once.
                $table->string('threshold_key', 24);
                $table->json('payload')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'kind', 'source_type', 'source_id', 'recipient_type', 'recipient_user_id', 'threshold_key'], 'hra_work_alerts_once_unique');
                $table->index(['recipient_user_id', 'read_at'], 'hra_work_alerts_recipient_idx');
                $table->index('employee_id', 'hra_work_alerts_employee_idx');
                $table->index(['created_by', 'kind'], 'hra_work_alerts_company_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_work_alerts');
    }
};
