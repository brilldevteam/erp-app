<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_request_steps')) {
            Schema::create('hra_approval_request_steps', function (Blueprint $table) {
                $table->id();
                // Snapshot of one chain step for one round: later chain edits never change a started request.
                $table->foreignId('approval_request_id')->constrained('hra_approval_requests')->cascadeOnDelete();
                $table->unsignedSmallInteger('round')->default(1);
                $table->foreignId('step_id')->nullable()->constrained('hra_approval_steps')->nullOnDelete();
                $table->unsignedSmallInteger('position');
                $table->string('name_en', 150);
                $table->string('name_ar', 150)->nullable();
                $table->string('kind', 12)->default('approve');
                $table->string('form_section', 40)->nullable();
                $table->string('approver_type', 20);
                $table->unsignedBigInteger('approver_role_id')->nullable();
                $table->unsignedBigInteger('approver_user_id')->nullable();
                // Resolved when the step becomes pending (mirror of hra_approval_step_assignees, kept for reading).
                $table->json('assignee_user_ids')->nullable();
                $table->boolean('is_fallback')->default(false);
                // waiting | pending | approved | rejected | returned | skipped | cancelled
                $table->string('status', 12)->default('waiting');
                $table->dateTime('activated_at')->nullable();
                $table->dateTime('due_at')->nullable();
                $table->dateTime('reminded_at')->nullable();
                $table->dateTime('escalated_at')->nullable();
                $table->unsignedBigInteger('escalation_user_id')->nullable();
                $table->unsignedBigInteger('escalated_to_user_id')->nullable();
                $table->foreignId('acted_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('on_behalf_of_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('acted_at')->nullable();
                $table->text('comment')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['approval_request_id', 'round', 'position'], 'hra_approval_rsteps_round_idx');
                $table->index(['created_by', 'status'], 'hra_approval_rsteps_status_idx');
                $table->index(['status', 'due_at'], 'hra_approval_rsteps_due_idx');
                $table->index('acted_by_user_id', 'hra_approval_rsteps_actor_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_request_steps');
    }
};
