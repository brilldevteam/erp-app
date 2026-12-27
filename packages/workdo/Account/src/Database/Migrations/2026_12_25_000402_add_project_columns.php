<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shakir #51 (C1a stage 8a): a nullable project_id (FK to finance_projects) on the 7 tables whose lines can carry a
 * project. No backfill: existing rows stay null ("Not assigned"), so every current report is unchanged.
 * Rerunnable: a table that already has exactly this column is left as it is; any other project_id stops the
 * migration with an error and is never skipped silently. One table per statement, so a slow table can be seen.
 */
return new class extends Migration
{
    private const TABLES = [
        'journal_entry_items', 'sales_invoice_items', 'purchase_invoice_items',
        'credit_note_items', 'debit_note_items', 'expenses', 'revenues',
    ];

    private const INDEX = 'journal_entry_items_project_entry_index';

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if ($this->hasExpectedColumn($name)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('project_id')->nullable()->constrained('finance_projects')->restrictOnDelete();
            });
        }

        $hasIndex = DB::selectOne('select 1 as found from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ?', ['journal_entry_items', self::INDEX]);
        if (!$hasIndex) {
            Schema::table('journal_entry_items', function (Blueprint $table) {
                $table->index(['project_id', 'journal_entry_id'], self::INDEX);
            });
        }
    }

    /** True when the column exists exactly as this migration makes it; false when absent; an error for anything else. */
    private function hasExpectedColumn(string $table): bool
    {
        $column = DB::selectOne('select column_type, is_nullable from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', [$table, 'project_id']);
        if (!$column) {
            return false;
        }
        $foreignKey = DB::selectOne('select referenced_table_name, referenced_column_name from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name is not null', [$table, 'project_id']);
        $found = strtolower($column->column_type ?? $column->COLUMN_TYPE).' '.($column->is_nullable ?? $column->IS_NULLABLE).' '.(($foreignKey->referenced_table_name ?? $foreignKey->REFERENCED_TABLE_NAME ?? '-').'.'.($foreignKey->referenced_column_name ?? $foreignKey->REFERENCED_COLUMN_NAME ?? '-'));
        if ($found !== 'bigint unsigned YES finance_projects.id') {
            throw new RuntimeException("{$table}.project_id exists but is not what this migration creates (found: {$found}; expected: bigint unsigned YES finance_projects.id). Fix the column by hand, then run the migration again.");
        }

        return true;
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('journal_entry_items', 'project_id');
        MigrationGuard::refuseDropWithData('sales_invoice_items', 'project_id');
        MigrationGuard::refuseDropWithData('purchase_invoice_items', 'project_id');
        MigrationGuard::refuseDropWithData('credit_note_items', 'project_id');
        MigrationGuard::refuseDropWithData('debit_note_items', 'project_id');
        MigrationGuard::refuseDropWithData('expenses', 'project_id');
        MigrationGuard::refuseDropWithData('revenues', 'project_id');
        // The foreign keys go first: MySQL lets the composite index serve the journal line key, so it cannot be dropped before it.
        foreach (array_reverse(self::TABLES) as $name) {
            if (DB::selectOne('select 1 as found from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name is not null', [$name, 'project_id'])) {
                Schema::table($name, fn (Blueprint $table) => $table->dropForeign(['project_id']));
            }
        }
        if (DB::selectOne('select 1 as found from information_schema.statistics where table_schema = database() and table_name = ? and index_name = ?', ['journal_entry_items', self::INDEX])) {
            Schema::table('journal_entry_items', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
        foreach (array_reverse(self::TABLES) as $name) {
            if (Schema::hasColumn($name, 'project_id')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropColumn('project_id'));
            }
        }
    }
};
