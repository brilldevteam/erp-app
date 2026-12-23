<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_events')) {
            // Append-only access and change log: every view, print, download, signature and decision.
            Schema::create('hra_form_events', function (Blueprint $table) {
                $table->id();
                // Null for events that belong to no single form (bulk download, blank print).
                $table->foreignId('form_request_id')->nullable()->constrained('hra_form_requests')->cascadeOnDelete();
                // view | create | edit | submit | sign | approve | reject | return | cancel | print | blank_print | download | bulk_download | attach
                $table->string('action', 20);
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 255)->nullable();
                $table->json('meta')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['form_request_id', 'id'], 'hra_form_events_form_idx');
                $table->index(['created_by', 'action', 'created_at'], 'hra_form_events_company_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_form_events');
    }
};
