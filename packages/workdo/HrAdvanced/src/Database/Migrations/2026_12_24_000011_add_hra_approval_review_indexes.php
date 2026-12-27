<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Schema review (Release 3): one step per form section in a chain (the section it signs and locks), and an index for the
 * inbox "done" tab (acted_by_user_id + acted_at). Safe to run twice.
 */
return new class extends Migration
{
    private function hasIndex(string $table, string $name): bool
    {
        return collect(Schema::getIndexes($table))->contains(fn ($i) => $i['name'] === $name);
    }

    public function up(): void
    {
        if (Schema::hasTable('hra_approval_steps') && !$this->hasIndex('hra_approval_steps', 'hra_approval_steps_section_unique')) {
            Schema::table('hra_approval_steps', function (Blueprint $table) {
                $table->unique(['chain_id', 'form_section'], 'hra_approval_steps_section_unique');
            });
        }
        if (Schema::hasTable('hra_approval_request_steps') && !$this->hasIndex('hra_approval_request_steps', 'hra_approval_rsteps_actor_at_idx')) {
            Schema::table('hra_approval_request_steps', function (Blueprint $table) {
                // Added before the single-column index is dropped, so the acted_by_user_id foreign key always has an index.
                $table->index(['acted_by_user_id', 'acted_at'], 'hra_approval_rsteps_actor_at_idx');
            });
            if ($this->hasIndex('hra_approval_request_steps', 'hra_approval_rsteps_actor_idx')) {
                Schema::table('hra_approval_request_steps', function (Blueprint $table) {
                    $table->dropIndex('hra_approval_rsteps_actor_idx');
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('hra_approval_request_steps') && $this->hasIndex('hra_approval_request_steps', 'hra_approval_rsteps_actor_at_idx')) {
            Schema::table('hra_approval_request_steps', function (Blueprint $table) {
                $table->index('acted_by_user_id', 'hra_approval_rsteps_actor_idx');
            });
            Schema::table('hra_approval_request_steps', function (Blueprint $table) {
                $table->dropIndex('hra_approval_rsteps_actor_at_idx');
            });
        }
        if (Schema::hasTable('hra_approval_steps') && $this->hasIndex('hra_approval_steps', 'hra_approval_steps_section_unique')) {
            Schema::table('hra_approval_steps', function (Blueprint $table) {
                // chain_id keeps its own foreign-key index from the create migration.
                $table->dropUnique('hra_approval_steps_section_unique');
            });
        }
    }
};
