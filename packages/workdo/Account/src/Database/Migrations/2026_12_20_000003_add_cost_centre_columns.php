<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Cost centres stage 2: a nullable cost_centre_id (FK to cost_centres) on 8 posting tables.
 * Rerunnable: a table that already has exactly this column (bigint unsigned, nullable, FK to cost_centres.id) is
 * left as it is. Any other existing cost_centre_id stops the migration with an error; it is never skipped silently.
 */
return new class extends Migration
{
    private const TABLES = [
        'journal_entry_items', 'sales_invoices', 'purchase_invoices', 'purchase_invoice_items',
        'credit_notes', 'debit_notes', 'expenses', 'revenues',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            if ($this->hasExpectedColumn($name)) {
                continue;
            }
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
            });
        }
    }

    /** True when the column exists exactly as this migration makes it; false when absent; an error for anything else. */
    private function hasExpectedColumn(string $table, string $name = 'cost_centre_id'): bool
    {
        $column = DB::selectOne('select column_type, is_nullable from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', [$table, $name]);
        if (!$column) {
            return false;
        }
        $foreignKey = DB::selectOne('select referenced_table_name, referenced_column_name from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name is not null', [$table, $name]);
        $found = strtolower($column->column_type ?? $column->COLUMN_TYPE).' '.($column->is_nullable ?? $column->IS_NULLABLE).' '.(($foreignKey->referenced_table_name ?? $foreignKey->REFERENCED_TABLE_NAME ?? '-').'.'.($foreignKey->referenced_column_name ?? $foreignKey->REFERENCED_COLUMN_NAME ?? '-'));
        if ($found !== 'bigint unsigned YES cost_centres.id') {
            throw new RuntimeException("{$table}.{$name} exists but is not what this migration creates (found: {$found}; expected: bigint unsigned YES cost_centres.id). Fix the column by hand, then run the migration again.");
        }

        return true;
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropConstrainedForeignId('cost_centre_id');
            });
        }
    }
};
