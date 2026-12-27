<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Shakir Part C, stage C2 (PROVISIONAL): value goods receipts and clear GRNI when the bill posts.
 * Nothing here changes an existing receipt, bill or journal: new columns default to "not valued".
 * Rerunnable: each part already present exactly as defined here is left alone; a part present in any other form
 * (other type, default, or only some of the columns) stops the migration with an error, never a silent skip.
 */
return new class extends Migration
{
    private const RECEIPT_COLUMNS = [
        'posting_mode' => 'varchar(20) NO quantity',
        'journal_entry_id' => 'bigint unsigned YES -',
    ];

    private const ITEM_COLUMNS = [
        'valued_quantity' => 'decimal(18,4) NO 0.0000',
        'unit_cost' => 'decimal(18,6) NO 0.000000',
        'value' => 'decimal(18,2) NO 0.00',
    ];

    private const MATCH_COLUMNS = ['id', 'purchase_invoice_id', 'purchase_invoice_item_id', 'purchase_order_item_id', 'quantity',
        'grni_amount', 'bill_amount', 'variance_amount', 'status', 'created_by', 'created_at', 'updated_at'];

    /** True when all columns exist exactly as defined; false when none exist; an error for anything in between. */
    private function present(string $table, array $expected): bool
    {
        $rows = DB::select('select column_name, column_type, is_nullable, column_default from information_schema.columns where table_schema = database() and table_name = ? and column_name in ('.implode(',', array_fill(0, count($expected), '?')).')', [$table, ...array_keys($expected)]);
        if (!$rows) {
            return false;
        }
        $found = [];
        foreach ($rows as $row) {
            $row = array_change_key_case((array) $row, CASE_LOWER);
            $found[$row['column_name']] = strtolower($row['column_type']).' '.$row['is_nullable'].' '.($row['column_default'] ?? '-');
        }
        ksort($found);
        $wanted = $expected;
        ksort($wanted);
        if ($found !== $wanted) {
            throw new RuntimeException("{$table} already has some GRNI columns in another form (found: ".json_encode($found).'; expected: '.json_encode($wanted).'). Fix them by hand, then run the migration again.');
        }

        return true;
    }

    public function up(): void
    {
        if (!$this->present('goods_receipts', self::RECEIPT_COLUMNS)) {
        Schema::table('goods_receipts', function (Blueprint $table) {
            // quantity = stage C1 behaviour (no stock, no journal); posted = stock moved and journal posted.
            $table->string('posting_mode', 20)->default('quantity')->after('status');
            $table->unsignedBigInteger('journal_entry_id')->nullable()->after('posting_mode');
        });
        }

        if (!$this->present('goods_receipt_items', self::ITEM_COLUMNS)) {
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            // The part of the line that moved stock and was valued (goods already stocked by a bill are not).
            $table->decimal('valued_quantity', 18, 4)->default(0)->after('unit_price');
            // Cost per unit in the company currency (order price x order rate) and the line value.
            $table->decimal('unit_cost', 18, 6)->default(0)->after('valued_quantity');
            $table->decimal('value', 18, 2)->default(0)->after('unit_cost');
        });
        }

        if (Schema::hasTable('goods_receipt_bill_matches')) {
            $columns = Schema::getColumnListing('goods_receipt_bill_matches');
            sort($columns);
            $expected = self::MATCH_COLUMNS;
            sort($expected);
            // Finance phase 2 D1a (2026_12_26_000501) adds goods_receipt_item_id later; that exact shape is also accepted.
            $withReceiptLine = array_merge(self::MATCH_COLUMNS, ['goods_receipt_item_id']);
            sort($withReceiptLine);
            if ($columns !== $expected && $columns !== $withReceiptLine) {
                throw new RuntimeException('goods_receipt_bill_matches already exists with other columns (found: '.implode(', ', $columns).'). Fix it by hand, then run the migration again.');
            }

            return;
        }

        Schema::create('goods_receipt_bill_matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_invoice_id')->constrained('purchase_invoices')->cascadeOnDelete();
            $table->foreignId('purchase_invoice_item_id')->constrained('purchase_invoice_items')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('purchase_order_items')->cascadeOnDelete();
            $table->decimal('quantity', 18, 4);
            $table->decimal('grni_amount', 18, 2);
            $table->decimal('bill_amount', 18, 2);
            $table->decimal('variance_amount', 18, 2);
            $table->string('status', 20)->default('active'); // active | reversed
            $table->unsignedBigInteger('created_by');
            $table->timestamps();
            $table->index(['purchase_order_item_id', 'status']);
            $table->index(['purchase_invoice_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('goods_receipt_bill_matches');
        Schema::table('goods_receipt_items', function (Blueprint $table) {
            $table->dropColumn(['valued_quantity', 'unit_cost', 'value']);
        });
        Schema::table('goods_receipts', function (Blueprint $table) {
            $table->dropColumn(['posting_mode', 'journal_entry_id']);
        });
    }
};
