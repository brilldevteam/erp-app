<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_user_establishments')) {
            Schema::create('hra_user_establishments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('establishment_id')->constrained('hra_establishments')->cascadeOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'establishment_id'], 'hra_user_est_unique');
                $table->index('establishment_id', 'hra_user_est_establishment_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_user_establishments');
    }
};
