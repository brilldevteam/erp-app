<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_attachments')) {
            Schema::create('hra_form_attachments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('form_request_id')->constrained('hra_form_requests')->cascadeOnDelete();
                // Which part of the form the scan belongs to (medical_certificate, scan, ...).
                $table->string('section', 40);
                $table->string('path', 255);
                $table->string('original_name', 150);
                $table->string('mime', 100)->nullable();
                $table->unsignedInteger('size')->default(0);
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['form_request_id', 'section'], 'hra_form_attachments_form_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_form_attachments');
    }
};
