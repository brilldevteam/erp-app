<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_alerts')) {
            // In-app alerts written by hra:leave-sync (the row is the notification, like hra_document_alerts).
            Schema::create('hra_leave_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('leave_application_id')->constrained('leave_applications')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // due_back | overdue | expiry_overlap
                $table->string('alert_type', 20);
                // Document id for expiry_overlap, 0 otherwise (keeps the unique key free of NULLs).
                $table->unsignedBigInteger('ref_id')->default(0);
                // hr | superior
                $table->string('recipient_type', 20);
                $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('sent_at')->nullable();
                $table->timestamp('read_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['leave_application_id', 'alert_type', 'ref_id', 'recipient_user_id'], 'hra_leave_alerts_once_unique');
                $table->index('recipient_user_id', 'hra_leave_alerts_recipient_idx');
                $table->index('employee_id', 'hra_leave_alerts_employee_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_alerts');
    }
};
