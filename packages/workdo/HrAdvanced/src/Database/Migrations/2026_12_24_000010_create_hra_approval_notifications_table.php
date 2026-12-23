<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_notifications')) {
            Schema::create('hra_approval_notifications', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('approval_request_id')->constrained('hra_approval_requests')->cascadeOnDelete();
                $table->foreignId('request_step_id')->nullable()->constrained('hra_approval_request_steps')->nullOnDelete();
                // assigned | reminder | escalated | returned | approved | rejected
                $table->string('type', 12);
                $table->dateTime('read_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['user_id', 'read_at'], 'hra_approval_notif_user_idx');
                $table->index('approval_request_id', 'hra_approval_notif_request_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_notifications');
    }
};
