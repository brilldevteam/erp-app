<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_user_signatures')) {
            // One stored signature per user, used for one-tap approval from the inbox.
            Schema::create('hra_user_signatures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('image_path', 255);
                $table->string('sha256', 64);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique('user_id', 'hra_user_signatures_user_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_user_signatures');
    }
};
