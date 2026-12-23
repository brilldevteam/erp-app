<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_templates')) {
            Schema::create('hra_form_templates', function (Blueprint $table) {
                $table->id();
                // Stable key of the form (joining, annual_leave, ...). Posting rules are keyed by it.
                $table->string('code', 40);
                $table->string('name_en', 150);
                $table->string('name_ar', 150)->nullable();
                // Request numbers read PREFIX-YYYY-0001.
                $table->string('number_prefix', 6);
                // The approval chain this form runs through (hra_approval_chains.code).
                $table->string('chain_code', 40);
                // Set after the first version exists (FK added by the versions migration).
                $table->unsignedBigInteger('current_version_id')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'code'], 'hra_form_templates_code_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_form_templates');
    }
};
