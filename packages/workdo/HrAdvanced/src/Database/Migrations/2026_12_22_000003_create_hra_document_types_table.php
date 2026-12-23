<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_document_types')) {
            Schema::create('hra_document_types', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40);
                $table->string('name_en');
                $table->string('name_ar')->nullable();
                $table->boolean('requires_number')->default(true);
                $table->boolean('is_core')->default(false);
                $table->json('alert_days')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'code'], 'hra_doctypes_company_code_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_document_types');
    }
};
