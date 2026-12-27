<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema review (Release 3, forms):
 * - template_id / template_version_id on hra_form_requests: RESTRICT -> CASCADE. InnoDB checks RESTRICT row by row, so deleting a
 *   company (which cascades to templates, versions AND requests) could fail depending on cascade order. Deleting a template or a
 *   published version in the app is refused by the models (HrFormTemplate / HrFormTemplateVersion), so nothing changes for users.
 * - Index for the default list order (created_by, created_at, id).
 * - hra_signatures: index on request_step_id, and at most ONE active (not voided) signature per form + section (generated column).
 * Safe to run twice.
 */
return new class extends Migration
{
    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] === $name);
    }

    private function fkAction(string $table, string $column): ?string
    {
        $fk = collect(Schema::getForeignKeys($table))->first(fn ($f) => $f['columns'] === [$column]);

        return $fk ? strtolower((string) $fk['on_delete']) . '|' . $fk['name'] : null;
    }

    public function up(): void
    {
        if (Schema::hasTable('hra_form_requests')) {
            foreach (['template_id' => 'hra_form_templates', 'template_version_id' => 'hra_form_template_versions'] as $column => $parent) {
                $current = $this->fkAction('hra_form_requests', $column);
                if ($current !== null && !str_starts_with($current, 'cascade')) {
                    $name = explode('|', $current)[1];
                    Schema::table('hra_form_requests', function (Blueprint $table) use ($name, $column, $parent) {
                        $table->dropForeign($name);
                        $table->foreign($column)->references('id')->on($parent)->cascadeOnDelete();
                    });
                }
            }
            if (!$this->hasIndex('hra_form_requests', 'hra_form_requests_list_idx')) {
                Schema::table('hra_form_requests', function (Blueprint $table) {
                    $table->index(['created_by', 'created_at', 'id'], 'hra_form_requests_list_idx');
                });
            }
        }

        if (Schema::hasTable('hra_signatures')) {
            if (!$this->hasIndex('hra_signatures', 'hra_signatures_step_idx')) {
                Schema::table('hra_signatures', function (Blueprint $table) {
                    $table->index('request_step_id', 'hra_signatures_step_idx');
                });
            }
            if (!Schema::hasColumn('hra_signatures', 'active_key')) {
                Schema::table('hra_signatures', function (Blueprint $table) {
                    // 1 while the signature is active, NULL once voided: the unique key then allows one active signature per section.
                    $table->unsignedTinyInteger('active_key')->nullable()->storedAs('IF(voided_at IS NULL, 1, NULL)');
                    $table->unique(['form_request_id', 'section', 'active_key'], 'hra_signatures_one_active');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_signatures') && Schema::hasColumn('hra_signatures', 'active_key')) {
            Schema::table('hra_signatures', function (Blueprint $table) {
                $table->dropUnique('hra_signatures_one_active');
                $table->dropColumn('active_key');
            });
        }
        if (Schema::hasTable('hra_signatures') && $this->hasIndex('hra_signatures', 'hra_signatures_step_idx')) {
            Schema::table('hra_signatures', fn (Blueprint $table) => $table->dropIndex('hra_signatures_step_idx'));
        }
        if (Schema::hasTable('hra_form_requests') && $this->hasIndex('hra_form_requests', 'hra_form_requests_list_idx')) {
            Schema::table('hra_form_requests', fn (Blueprint $table) => $table->dropIndex('hra_form_requests_list_idx'));
        }
        // The foreign keys stay CASCADE on rollback (RESTRICT could block deleting a company).
    }
};
