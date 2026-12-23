<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_exit_tasks') || !Schema::hasTable('hra_exit_cases')) {
            return;
        }
        Schema::create('hra_exit_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exit_case_id')->constrained('hra_exit_cases')->cascadeOnDelete();
            // clearance_section | authority_report | handover_note | manual
            $table->string('kind', 20);
            // One task per case and key: clearance:<section>, authority_report, handover_note, manual:<random>
            $table->string('task_key', 60);
            // Form section the task belongs to (clearance_section only), e.g. dept_head, it_vehicle, hr_officer, accounts.
            $table->string('section', 40)->nullable();
            $table->string('title', 190);
            $table->date('due_date')->nullable();
            // open | done | cancelled
            $table->string('status', 10)->default('open');
            $table->dateTime('completed_at')->nullable();
            $table->unsignedBigInteger('completed_by')->nullable();
            $table->text('completed_note')->nullable();
            $table->unsignedBigInteger('assigned_user_id')->nullable();
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['exit_case_id', 'task_key'], 'hra_exit_tasks_case_key_unique');
            $table->index(['created_by', 'status', 'due_date'], 'hra_exit_tasks_open_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_exit_tasks');
    }
};
