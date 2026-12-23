<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_requests')) {
            Schema::create('hra_approval_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('chain_id')->nullable()->constrained('hra_approval_chains')->nullOnDelete();
                $table->string('chain_code', 40);
                // What is being approved (e.g. form_request). One approval request per subject; resubmits start a new round.
                $table->string('subject_type', 40);
                $table->unsignedBigInteger('subject_id');
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('requester_user_id')->nullable()->constrained('users')->nullOnDelete();
                // pending | approved | rejected | returned | cancelled
                $table->string('status', 12)->default('pending');
                $table->unsignedSmallInteger('round')->default(1);
                $table->unsignedSmallInteger('current_position')->nullable();
                $table->json('context')->nullable();
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('completed_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'subject_type', 'subject_id'], 'hra_approval_requests_subject_unique');
                $table->index(['created_by', 'status'], 'hra_approval_requests_status_idx');
                $table->index('employee_id', 'hra_approval_requests_employee_idx');
                $table->index('requester_user_id', 'hra_approval_requests_requester_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_requests');
    }
};
