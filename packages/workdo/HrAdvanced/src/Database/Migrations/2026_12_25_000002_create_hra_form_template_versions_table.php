<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_template_versions')) {
            Schema::create('hra_form_template_versions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('template_id')->constrained('hra_form_templates')->cascadeOnDelete();
                $table->unsignedInteger('revision');
                // The format box printed on the form. Company data: placeholders until HR confirms the real values.
                $table->string('format_no', 40)->nullable();
                $table->date('issue_date')->nullable();
                $table->date('revision_date')->nullable();
                $table->boolean('format_is_placeholder')->default(true);
                // {sections: [{key, title_en, title_ar, type, signed_by, fields: [...], items?: [...]}]}
                $table->json('schema');
                // Back page (page 2 of the print): conditions / undertaking text.
                $table->text('conditions_en')->nullable();
                $table->text('conditions_ar')->nullable();
                // {to: string[], cc: string[]}
                $table->json('distribution')->nullable();
                // draft | published. A published version never changes: an edit is a new revision.
                $table->string('status', 10)->default('draft');
                $table->dateTime('published_at')->nullable();
                $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['template_id', 'revision'], 'hra_form_versions_revision_unique');
                $table->index(['created_by', 'status'], 'hra_form_versions_company_idx');
            });
        }
        // The published version a template currently uses. Set null if that version row is ever removed.
        if (Schema::hasTable('hra_form_templates') && Schema::hasColumn('hra_form_templates', 'current_version_id')) {
            try {
                Schema::table('hra_form_templates', function (Blueprint $table) {
                    $table->foreign('current_version_id', 'hra_form_templates_version_fk')->references('id')->on('hra_form_template_versions')->nullOnDelete();
                });
            } catch (\Throwable) {
                // Already added (re-run).
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_form_templates')) {
            try {
                Schema::table('hra_form_templates', fn (Blueprint $table) => $table->dropForeign('hra_form_templates_version_fk'));
            } catch (\Throwable) {
            }
        }
        Schema::dropIfExists('hra_form_template_versions');
    }
};
