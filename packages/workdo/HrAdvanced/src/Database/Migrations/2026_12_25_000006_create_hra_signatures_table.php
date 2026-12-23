<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_signatures')) {
            // Append-only evidence. Only voided_at may change (when a form is returned, the round's signatures are voided).
            Schema::create('hra_signatures', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_request_id')->constrained('hra_form_requests')->cascadeOnDelete();
                // hra_approval_request_steps.id of the step signed (null for the employee's own signature). No FK: engine is separate.
                $table->unsignedBigInteger('request_step_id')->nullable();
                $table->unsignedSmallInteger('round')->default(1);
                // The form section this signature locks (employee-signed sections use the section key 'request').
                $table->string('section', 40);
                // Kept even if the user is removed: the name and role are copied below.
                $table->foreignId('signer_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('signer_name', 150);
                $table->string('signer_role', 150)->nullable();
                $table->unsignedBigInteger('on_behalf_of_user_id')->nullable();
                // drawn | stored
                $table->string('method', 10);
                $table->string('image_path', 255);
                $table->string('image_sha256', 64);
                // Hash of the section data at the moment of signing: proves what was signed.
                $table->string('data_sha256', 64);
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->dateTime('signed_at');
                $table->dateTime('voided_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['form_request_id', 'section', 'voided_at'], 'hra_signatures_form_section_idx');
                $table->index('signer_user_id', 'hra_signatures_signer_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_signatures');
    }
};
