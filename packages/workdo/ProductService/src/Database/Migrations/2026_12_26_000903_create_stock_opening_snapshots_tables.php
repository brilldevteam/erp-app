<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 E1c (PROVISIONAL): the opening valuation of stock that was on hand before inventory costing recorded
 * it. A snapshot is taken today under the product locks, every line needs a confirmed cost or an explicit Unknown, and
 * one approved snapshot is active per company (unique `active`). Approval writes ordinary inflow layers; an optional
 * difference journal ties the history to GL 1200. Additive only (plan section 13.5).
 */
return new class extends Migration
{
    private const SNAPSHOT = ['id', 'created_by', 'snapshot_date', 'cutoff_at', 'status', 'active', 'creator_id', 'approver_id', 'approved_at', 'journal_id',
        'journal_reason', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'created_at', 'updated_at'];

    private const LINES = ['id', 'snapshot_id', 'product_id', 'warehouse_id', 'quantity', 'suggested_cost', 'suggested_basis', 'cost', 'basis', 'confirmed',
        'created_at', 'updated_at'];

    private const LINES_UNIQUE = 'stock_opening_lines_snapshot_product_warehouse_unique';

    public function up(): void
    {
        $this->guard('stock_opening_snapshots', self::SNAPSHOT) || Schema::create('stock_opening_snapshots', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->date('snapshot_date');
            $table->timestamp('cutoff_at')->nullable();
            $table->string('status', 20)->default('draft');   // draft, approved, cancelled
            $table->boolean('active')->nullable();             // true while approved; null otherwise, so one active per company
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->unsignedBigInteger('approver_id')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('journal_id')->nullable();
            $table->string('journal_reason', 500)->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'active']);
            $table->index(['created_by', 'status']);
        });

        $this->guard('stock_opening_snapshot_lines', self::LINES) || Schema::create('stock_opening_snapshot_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('snapshot_id');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id');
            $table->decimal('quantity', 15, 4);
            $table->decimal('suggested_cost', 15, 6)->nullable();
            $table->string('suggested_basis', 120)->nullable();
            $table->decimal('cost', 15, 6)->nullable();        // null + confirmed = Unknown
            $table->string('basis', 120)->nullable();
            $table->boolean('confirmed')->default(false);
            $table->timestamps();
            $table->unique(['snapshot_id', 'product_id', 'warehouse_id'], self::LINES_UNIQUE);
        });

        // The first release used Laravel's default index name (71 characters), which MySQL refuses (limit 64) after the
        // table itself was created. Add the unique index to a table left without it.
        if (!collect(Schema::getIndexes('stock_opening_snapshot_lines'))->contains(fn ($i) => $i['unique']
            && $i['columns'] === ['snapshot_id', 'product_id', 'warehouse_id'])) {
            Schema::table('stock_opening_snapshot_lines', function (Blueprint $table) {
                $table->unique(['snapshot_id', 'product_id', 'warehouse_id'], self::LINES_UNIQUE);
            });
        }
    }

    private function guard(string $table, array $expected): bool
    {
        if (!Schema::hasTable($table)) {
            return false;
        }
        $columns = Schema::getColumnListing($table);
        sort($columns);
        sort($expected);
        if ($columns !== $expected) {
            throw new RuntimeException("$table exists with unexpected columns: ".implode(', ', $columns));
        }

        return true;
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('stock_opening_snapshots');
        if (Schema::hasTable('stock_opening_snapshots') && DB::table('stock_opening_snapshots')->where('status', 'approved')->exists()) {
            throw new RuntimeException('An opening valuation is approved. Cancel it before rolling back.');
        }
        Schema::dropIfExists('stock_opening_snapshot_lines');
        Schema::dropIfExists('stock_opening_snapshots');
    }
};
