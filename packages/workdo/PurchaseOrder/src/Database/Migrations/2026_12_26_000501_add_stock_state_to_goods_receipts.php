<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, D1a (docs/plans/finance-phase-2-postings-plan.md): a goods receipt moves stock only, with
 * no journal. Adds an explicit "stock moved" flag (old C2 receipts with posting_mode = 'posted' moved stock,
 * so they are marked), the receipt line each bill match used, and makes the C2 amount columns optional:
 * new matches store a quantity only. Nothing existing is changed or deleted.
 * Rerunnable: a part already present exactly as defined here is left alone; any other form stops with an error.
 */
return new class extends Migration
{
    private function column(string $table, string $column): ?string
    {
        $row = DB::selectOne('select column_type, is_nullable, column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name = ?', [$table, $column]);
        if (!$row) {
            return null;
        }
        $row = array_change_key_case((array) $row, CASE_LOWER);

        return strtolower($row['column_type']).' '.$row['is_nullable'].' '.($row['column_default'] ?? '-');
    }

    private function expect(string $table, string $column, string $wanted): bool
    {
        $found = $this->column($table, $column);
        if ($found === null) {
            return false;
        }
        if ($found !== $wanted) {
            throw new RuntimeException("{$table}.{$column} already exists in another form (found: {$found}; expected: {$wanted}). Fix it by hand, then run the migration again.");
        }

        return true;
    }

    public function up(): void
    {
        if (!$this->expect('goods_receipts', 'stock_moved', 'tinyint(1) NO 0')) {
            Schema::table('goods_receipts', function (Blueprint $table) {
                $table->boolean('stock_moved')->default(false)->after('posting_mode');
            });
            DB::table('goods_receipts')->where('posting_mode', 'posted')->update(['stock_moved' => true]);
        }

        if (!$this->expect('goods_receipt_bill_matches', 'goods_receipt_item_id', 'bigint unsigned YES -')) {
            Schema::table('goods_receipt_bill_matches', function (Blueprint $table) {
                $table->foreignId('goods_receipt_item_id')->nullable()->after('purchase_order_item_id')
                    ->constrained('goods_receipt_items')->restrictOnDelete();
            });
        }

        foreach (['grni_amount', 'bill_amount', 'variance_amount'] as $column) {
            $found = $this->column('goods_receipt_bill_matches', $column);
            if ($found === 'decimal(18,2) NO -') {
                Schema::table('goods_receipt_bill_matches', fn (Blueprint $table) => $table->decimal($column, 18, 2)->nullable()->change());
            } elseif ($found !== 'decimal(18,2) YES -') {
                throw new RuntimeException("goods_receipt_bill_matches.{$column} is in an unexpected form ({$found}). Fix it by hand, then run the migration again.");
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('goods_receipt_bill_matches', 'goods_receipt_item_id');
        MigrationGuard::refuseDropWithData('goods_receipts', 'stock_moved', 0);
        // New matches have no amounts; making the columns required again would lose them, so stop instead.
        if (DB::table('goods_receipt_bill_matches')->whereNull('grni_amount')->exists()) {
            throw new RuntimeException('goods_receipt_bill_matches holds quantity-only matches made after D1a. Roll back the code first and keep this migration.');
        }
        foreach (['grni_amount', 'bill_amount', 'variance_amount'] as $column) {
            Schema::table('goods_receipt_bill_matches', fn (Blueprint $table) => $table->decimal($column, 18, 2)->nullable(false)->change());
        }
        Schema::table('goods_receipt_bill_matches', function (Blueprint $table) {
            $table->dropConstrainedForeignId('goods_receipt_item_id');
        });
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropColumn('stock_moved');
        });
    }
};
