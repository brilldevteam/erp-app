<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_document_alerts')) {
            Schema::create('hra_document_alerts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('document_id')->constrained('hra_documents')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // 90 | 60 | 30 | 0 (expired today)
                $table->unsignedSmallInteger('threshold_days');
                // hr | employee | superior
                $table->string('recipient_type', 20);
                $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamp('sent_at')->nullable();
                // The alert row is the in-app notification: the recipient sees it in the alerts list until read_at is set.
                $table->timestamp('read_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['document_id', 'threshold_days', 'recipient_type', 'recipient_user_id'], 'hra_alerts_once_unique');
                $table->index('employee_id', 'hra_alerts_employee_idx');
                $table->index('recipient_user_id', 'hra_alerts_recipient_idx');
                $table->index('created_by', 'hra_alerts_company_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_document_alerts');
    }
};
