<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_two_factor')) {
            // One row per user that set up two-step sign-in for HR Advanced (authenticator app).
            Schema::create('hra_two_factor', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->text('secret');                        // encrypted by the model
                $table->text('recovery_codes')->nullable();    // encrypted JSON list of HMAC hashes of the unused codes
                $table->dateTime('confirmed_at')->nullable();  // null = set up but never confirmed: it does not protect anything yet
                $table->unsignedBigInteger('last_used_step')->nullable(); // 30-second step of the last accepted code: a code works once
                $table->dateTime('last_verified_at')->nullable();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete(); // the company
                $table->timestamps();

                $table->unique('user_id', 'hra_two_factor_user_unique');
                $table->index('created_by', 'hra_two_factor_company_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_two_factor');
    }
};
