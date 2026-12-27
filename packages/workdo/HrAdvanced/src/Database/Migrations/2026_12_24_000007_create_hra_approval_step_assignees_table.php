<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_step_assignees')) {
            Schema::create('hra_approval_step_assignees', function (Blueprint $table) {
                $table->id();
                // Indexable list of who may act on a pending step (the inbox query). source: resolved | escalated.
                $table->foreignId('request_step_id')->constrained('hra_approval_request_steps')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('source', 10)->default('resolved');
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['request_step_id', 'user_id'], 'hra_approval_assignees_unique');
                $table->index(['user_id', 'request_step_id'], 'hra_approval_assignees_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_step_assignees');
    }
};
