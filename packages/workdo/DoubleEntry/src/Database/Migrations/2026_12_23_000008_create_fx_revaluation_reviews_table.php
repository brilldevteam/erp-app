<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shakir Step 5 stage S3 (PROVISIONAL): an accountant's review of a document the FX revaluation preview
 * flags (rate 1, no rate, or payments that do not explain the balance). A review lets the document into
 * the proposed journal only while the document still matches the snapshot taken at review time. It never
 * changes the document, its payments or its rate.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fx_revaluation_reviews')) {
            Schema::create('fx_revaluation_reviews', function (Blueprint $table) {
                $table->id();
                $table->string('document_type', 30);                // sales_invoice or purchase_invoice
                $table->unsignedBigInteger('document_id');
                $table->string('document_number')->nullable();
                $table->char('fingerprint', 64);                    // sha256 of the reviewed values
                $table->json('snapshot');                           // the values the fingerprint covers
                $table->string('reason', 1000);
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'document_type', 'document_id'], 'fx_reviews_document_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_revaluation_reviews');
    }
};
