<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_delegations')) {
            Schema::create('hra_approval_delegations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('delegate_user_id')->constrained('users')->cascadeOnDelete();
                $table->date('starts_on');
                $table->date('ends_on');
                $table->string('reason', 255)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['delegate_user_id', 'is_active', 'starts_on', 'ends_on'], 'hra_approval_deleg_delegate_idx');
                $table->index(['created_by', 'user_id'], 'hra_approval_deleg_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_delegations');
    }
};
