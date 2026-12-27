<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_actions')) {
            Schema::create('hra_approval_actions', function (Blueprint $table) {
                $table->id();
                // Append-only log. actor_user_id null = the system (escalation job).
                $table->foreignId('approval_request_id')->constrained('hra_approval_requests')->cascadeOnDelete();
                $table->foreignId('request_step_id')->nullable()->constrained('hra_approval_request_steps')->nullOnDelete();
                $table->unsignedSmallInteger('round')->default(1);
                // submit | approve | reject | return | resubmit | cancel | remind | escalate | skip
                $table->string('action', 12);
                $table->unsignedBigInteger('actor_user_id')->nullable();
                $table->unsignedBigInteger('on_behalf_of_user_id')->nullable();
                $table->text('comment')->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['approval_request_id', 'id'], 'hra_approval_actions_request_idx');
                $table->index('actor_user_id', 'hra_approval_actions_actor_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_actions');
    }
};
