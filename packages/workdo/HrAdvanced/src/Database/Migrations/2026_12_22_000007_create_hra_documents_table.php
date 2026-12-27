<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_documents')) {
            Schema::create('hra_documents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // Cascade: types are company data; the controller refuses to delete a type that has documents.
                $table->foreignId('document_type_id')->constrained('hra_document_types')->cascadeOnDelete();
                $table->string('number', 100)->nullable();
                $table->date('issue_date')->nullable();
                $table->date('expiry_date')->nullable();
                $table->string('file_path')->nullable();
                $table->string('original_name')->nullable();
                $table->unsignedInteger('version')->default(1);
                $table->boolean('is_current')->default(true);
                $table->unsignedBigInteger('supersedes_id')->nullable();
                $table->json('meta')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->foreign('supersedes_id', 'hra_documents_supersedes_fk')->references('id')->on('hra_documents')->nullOnDelete();
                $table->index(['employee_id', 'document_type_id', 'is_current'], 'hra_documents_emp_type_current_idx');
                $table->index(['created_by', 'is_current', 'expiry_date'], 'hra_documents_expiry_idx');
                $table->index('supersedes_id', 'hra_documents_supersedes_idx');
                // A version number is used once per employee and type. The rule "one current row per employee and type" is kept by the
                // renewal/import code (transaction + lockForUpdate), not by the database: types such as vaccine doses may have several current rows.
                $table->unique(['employee_id', 'document_type_id', 'version'], 'hra_documents_version_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_documents');
    }
};
