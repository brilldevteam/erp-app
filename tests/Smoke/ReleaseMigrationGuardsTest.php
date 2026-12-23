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
        $this->assertSame([], $statements, 'a rerun on the expected schema changes nothing');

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
}
