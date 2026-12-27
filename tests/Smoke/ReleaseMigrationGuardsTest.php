<?php

namespace Tests\Smoke;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

/**
 * Release blocker B4: the two migrations that add columns to existing tables can be run again safely. A part that
 * already exists exactly as defined is left alone (no DDL is run, so this test changes nothing); a part that exists in
 * another form stops the migration with an error instead of being skipped. No DDL runs here: MySQL would commit it.
 */
class ReleaseMigrationGuardsTest extends TestCase
{
    private function migration(string $path): object
    {
        return require base_path($path);
    }

    private function invokePrivate(object $migration, string $method, ...$args): mixed
    {
        return (new \ReflectionMethod($migration, $method))->invoke($migration, ...$args);
    }

    public function test_cost_centre_columns_rerun_only_when_exactly_as_expected(): void
    {
        $migration = $this->migration('packages/workdo/Account/src/Database/Migrations/2026_12_20_000003_add_cost_centre_columns.php');
        foreach (['journal_entry_items', 'sales_invoices', 'purchase_invoices', 'purchase_invoice_items', 'credit_notes', 'debit_notes', 'expenses', 'revenues'] as $table) {
            $this->assertTrue($this->invokePrivate($migration, 'hasExpectedColumn', $table), "$table.cost_centre_id is recognised");
        }
        $this->assertFalse($this->invokePrivate($migration, 'hasExpectedColumn', 'users'), 'absent column: the migration adds it');

        // Same name, other definition (here a NOT NULL FK to users): an error, never a skip.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('exists but is not what this migration creates');
        $this->invokePrivate($migration, 'hasExpectedColumn', 'purchase_invoices', 'vendor_id');
    }

    public function test_cost_centre_migration_rerun_runs_no_ddl(): void
    {
        $migration = $this->migration('packages/workdo/Account/src/Database/Migrations/2026_12_20_000003_add_cost_centre_columns.php');
        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            if (preg_match('/^\s*(alter|create|drop)\b/i', $query->sql)) {
                $statements[] = $query->sql;
            }
        });
        $migration->up();
        $this->assertSame([], $statements);
    }

    public function test_grni_columns_rerun_only_when_exactly_as_expected(): void
    {
        $migration = $this->migration('packages/workdo/PurchaseOrder/src/Database/Migrations/2026_12_23_000002_add_grni_posting_to_goods_receipts.php');
        $receipt = (new \ReflectionClassConstant($migration, 'RECEIPT_COLUMNS'))->getValue();
        $items = (new \ReflectionClassConstant($migration, 'ITEM_COLUMNS'))->getValue();
        $this->assertTrue($this->invokePrivate($migration, 'present', 'goods_receipts', $receipt));
        $this->assertTrue($this->invokePrivate($migration, 'present', 'goods_receipt_items', $items));
        $this->assertFalse($this->invokePrivate($migration, 'present', 'users', $receipt), 'absent columns: the migration adds them');

        $statements = [];
        DB::listen(function ($query) use (&$statements) {
            if (preg_match('/^\s*(alter|create|drop)\b/i', $query->sql)) {
                $statements[] = $query->sql;
            }
        });
        $migration->up();
        $this->assertSame([], $statements, 'a rerun on the expected schema changes nothing (the match table may already have the D1a receipt line column)');
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasColumn('goods_receipt_bill_matches', 'goods_receipt_item_id'), 'D1a column present locally');

        // Only some columns, or another definition: an error.
        foreach ([['posting_mode' => 'varchar(20) NO quantity', 'missing_column' => 'int NO 0'], ['posting_mode' => 'varchar(30) NO quantity', 'journal_entry_id' => 'bigint unsigned YES -']] as $expected) {
            try {
                $this->invokePrivate($migration, 'present', 'goods_receipts', $expected);
                $this->fail('a conflicting schema must stop the migration');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('in another form', $e->getMessage());
            }
        }
    }

    /** Phase 2: every new migration, run again on the migrated database, runs no DDL (blocked before it executes). */
    public function test_phase2_migrations_rerun_runs_no_ddl(): void
    {
        $files = glob(base_path('packages/workdo/*/src/Database/Migrations/2026_12_2[3-7]_*.php'));
        $files = array_values(array_filter($files, fn ($f) => ! str_starts_with(basename($f), '2026_12_23_0000')));
        $this->assertGreaterThanOrEqual(34, count($files));
        DB::connection()->beforeExecuting(function ($sql) {
            if (preg_match('/^\s*(alter|create|drop|rename|truncate)\b/i', $sql)) {
                throw new RuntimeException('DDL on rerun: '.$sql);
            }
        });
        DB::beginTransaction();
        try {
            foreach ($files as $file) {
                $this->migration(substr($file, strlen(base_path()) + 1))->up();
            }
        } finally {
            DB::rollBack();
        }
        $this->assertTrue(true);
    }

    public function test_guard_expect_column_exact_absent_and_conflict(): void
    {
        $actual = \App\Support\MigrationGuard::column('customers', 'customer_group');
        $this->assertSame('varchar(100) YES -', $actual);
        $this->assertTrue(\App\Support\MigrationGuard::expectColumn('customers', 'customer_group', 'varchar(100) YES -'));
        $this->assertFalse(\App\Support\MigrationGuard::expectColumn('customers', 'zz_not_a_column', 'varchar(100) YES -'));
        $this->expectException(RuntimeException::class);
        \App\Support\MigrationGuard::expectColumn('customers', 'customer_group', 'varchar(50) YES -');
    }

    public function test_guard_expect_column_wrong_foreign_key_stops(): void
    {
        $this->expectException(RuntimeException::class);
        \App\Support\MigrationGuard::expectColumn('customers', 'responsible_user_id', 'bigint unsigned YES -', 'chart_of_accounts.id');
    }

    public function test_guard_expect_table_and_require_table(): void
    {
        $this->assertFalse(\App\Support\MigrationGuard::expectTable('zz_no_such_table', ['id']));
        try {
            \App\Support\MigrationGuard::expectTable('finance_projects', ['id']);
            $this->fail('A table with other columns must stop the migration.');
        } catch (RuntimeException) {
        }
        $this->expectException(RuntimeException::class);
        \App\Support\MigrationGuard::requireTable('zz_no_such_table');
    }

    public function test_guard_refuses_rollback_with_data(): void
    {
        \App\Support\MigrationGuard::refuseDropWithData('zz_no_such_table');
        \App\Support\MigrationGuard::refuseDropWithData('customers', 'zz_not_a_column');
        $this->assertGreaterThan(0, DB::table('chart_of_accounts')->count());
        $this->expectException(RuntimeException::class);
        \App\Support\MigrationGuard::refuseDropWithData('chart_of_accounts');
    }
}
