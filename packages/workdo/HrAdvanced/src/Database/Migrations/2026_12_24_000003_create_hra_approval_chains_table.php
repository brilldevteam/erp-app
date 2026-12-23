<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_chains')) {
            Schema::create('hra_approval_chains', function (Blueprint $table) {
                $table->id();
                $table->string('code', 40);
                $table->string('name_en', 150);
                $table->string('name_ar', 150)->nullable();
                $table->text('description')->nullable();
                $table->boolean('is_active')->default(true);
                // True while at least one approver of the chain is not set by HR.
                $table->boolean('is_placeholder')->default(false);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'code'], 'hra_approval_chains_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_chains');
    }
};
