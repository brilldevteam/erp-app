<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_sequences')) {
            Schema::create('hra_form_sequences', function (Blueprint $table) {
                $table->id();
                $table->string('prefix', 6);
                $table->unsignedSmallInteger('year');
                $table->unsignedInteger('last_number')->default(0);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                // One counter per company, prefix and year. The row is locked while a number is taken.
                $table->unique(['created_by', 'prefix', 'year'], 'hra_form_sequences_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_form_sequences');
    }
};
