<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_settings')) {
            Schema::create('hra_settings', function (Blueprint $table) {
                $table->id();
                // Company settings of HR Advanced (approval thresholds, escalation). is_confirmed stays false until HR saves the value.
                $table->string('key', 60);
                $table->text('value')->nullable();
                $table->boolean('is_confirmed')->default(false);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'key'], 'hra_settings_company_key_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_settings');
    }
};
