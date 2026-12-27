<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Release safeguards for migrations that change live tables (finance phase 2).
 *
 * - A migration run again must find either nothing or exactly what it creates. Anything else stops it with a
 *   clear message; it is never skipped silently.
 * - A rollback never drops a table or column that holds data; it stops with a message instead. On live we never
 *   run migrate:rollback; this protects local and staging copies too.
 */
class MigrationGuard
{
    /** "type NULLABLE default" of a column, for example "tinyint(1) NO 0" or "bigint unsigned YES -"; null when absent. */
    public static function column(string $table, string $column): ?string
    {
        $row = DB::selectOne('select column_type, is_nullable, column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', [$table, $column]);
        if (!$row) {
            return null;
        }
        $row = array_change_key_case((array) $row, CASE_LOWER);
        $default = $row['column_default'];
        if (is_string($default)) {
            $default = trim($default, "'");
        }

        return strtolower((string) $row['column_type']).' '.$row['is_nullable'].' '.($default === null || strtoupper((string) $default) === 'NULL' ? '-' : $default);
    }

    /** "table.column" a column references by foreign key, or null. */
    public static function foreignKey(string $table, string $column): ?string
    {
        $row = DB::selectOne('select referenced_table_name, referenced_column_name from information_schema.key_column_usage where table_schema = database() and table_name = ? and column_name = ? and referenced_table_name is not null', [$table, $column]);
        if (!$row) {
            return null;
        }
        $row = array_change_key_case((array) $row, CASE_LOWER);

        return $row['referenced_table_name'].'.'.$row['referenced_column_name'];
    }

    /**
     * True when the column already exists exactly as $wanted ("type NULLABLE default") with the foreign key $references
     * (or none when null); false when it does not exist; an error for any other form.
     */
    public static function expectColumn(string $table, string $column, string $wanted, ?string $references = null): bool
    {
        $found = self::column($table, $column);
        if ($found === null) {
            return false;
        }
        $fk = self::foreignKey($table, $column);
        if ($found !== $wanted || $fk !== $references) {
            throw new RuntimeException("{$table}.{$column} already exists in another form (found: {$found}, references ".($fk ?? 'nothing')."; expected: {$wanted}, references ".($references ?? 'nothing').'). Fix it by hand, then run the migration again.');
        }

        return true;
    }

    /** True when the table exists with exactly these column names; false when it does not exist; an error otherwise. */
    public static function expectTable(string $table, array $columns): bool
    {
        if (!Schema::hasTable($table)) {
            return false;
        }
        $found = Schema::getColumnListing($table);
        sort($found);
        sort($columns);
        if ($found !== $columns) {
            throw new RuntimeException("Table {$table} already exists with other columns (found: ".implode(', ', $found).'). Fix it by hand, then run the migration again.');
        }

        return true;
    }

    /** Stops the migration when a table it must change is missing (instead of skipping it silently). */
    public static function requireTable(string $table): void
    {
        if (!Schema::hasTable($table)) {
            throw new RuntimeException("Table {$table} is missing. Run the migrations of its module first, then run this migration again.");
        }
    }

    /**
     * Stops a rollback when the table has rows, or (with $column) when any row has a value in that column other
     * than null or $empty. A missing table or column is fine (nothing to lose).
     */
    public static function refuseDropWithData(string $table, ?string $column = null, mixed $empty = null): void
    {
        if (!Schema::hasTable($table) || ($column !== null && !Schema::hasColumn($table, $column))) {
            return;
        }
        $query = DB::table($table);
        if ($column !== null) {
            $query->whereNotNull($column);
            if ($empty !== null) {
                $query->where($column, '!=', $empty);
            }
        }
        if ($query->exists()) {
            $what = $column !== null ? "{$table}.{$column} holds values" : "{$table} holds rows";
            throw new RuntimeException("Rollback refused: {$what}. Removing it would lose data. Export or clear it by hand first.");
        }
    }
}
