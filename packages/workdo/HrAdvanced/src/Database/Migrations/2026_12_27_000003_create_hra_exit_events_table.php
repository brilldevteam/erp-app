<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_exit_events') || !Schema::hasTable('hra_exit_cases')) {
            return;
        }
        // Append-only trail of an exit case (created, forms linked, tasks, settlement steps, close). Never updated or deleted by the app.
        Schema::create('hra_exit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exit_case_id')->constrained('hra_exit_cases')->cascadeOnDelete();
            $table->string('action', 40);
            $table->unsignedBigInteger('actor_user_id')->nullable();
            $table->text('note')->nullable();
            $table->json('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['exit_case_id', 'id'], 'hra_exit_events_case_idx');
            $table->index(['created_by', 'action'], 'hra_exit_events_company_action_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_exit_events');
    }
};
