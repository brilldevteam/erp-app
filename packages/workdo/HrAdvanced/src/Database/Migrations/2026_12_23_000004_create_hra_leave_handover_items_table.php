<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_handover_items')) {
            Schema::create('hra_leave_handover_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('leave_application_id')->constrained('leave_applications')->cascadeOnDelete();
                $table->string('label', 150);
                $table->string('department', 150)->nullable();
                $table->foreignId('confirmed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('confirmed_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index('leave_application_id', 'hra_handover_items_app_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_handover_items');
    }
};
