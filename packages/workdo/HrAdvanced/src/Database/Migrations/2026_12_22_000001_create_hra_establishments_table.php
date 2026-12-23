<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_establishments')) {
            Schema::create('hra_establishments', function (Blueprint $table) {
                $table->id();
                $table->string('name_en');
                $table->string('name_ar')->nullable();
                $table->string('cr_number', 50)->nullable();
                $table->string('computer_card_number', 50)->nullable();
                $table->string('sponsor_name')->nullable();
                $table->string('logo_path')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'name_en'], 'hra_est_company_name_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_establishments');
    }
};
