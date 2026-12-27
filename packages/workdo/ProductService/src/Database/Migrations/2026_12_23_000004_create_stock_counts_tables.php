<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Stock counts (Shakir Part C, stage C4, PROVISIONAL): a count sheet per warehouse that is counted, submitted,
 * approved (stock set to the counted quantity, gain/loss journal when posting is on) and can be reversed.
 * Old manual adjustments are not touched.
 * Rollback: drop both tables and the permissions. Reverse approved counts first if their journals must go.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-stock-counts' => 'Manage Stock Counts',
        'create-stock-counts' => 'Create Stock Counts',
        'approve-stock-counts' => 'Approve Stock Counts',
        'reverse-stock-counts' => 'Reverse Stock Counts',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('stock_counts')) {
            Schema::create('stock_counts', function (Blueprint $table) {
                $table->id();
                $table->string('count_number');
                $table->unsignedBigInteger('warehouse_id');
                $table->date('count_date');
                $table->string('status')->default('draft'); // draft, submitted, approved, reversed, cancelled
                $table->text('notes')->nullable();
                $table->string('valuation_method')->nullable(); // the method used at approval
                $table->string('posting_mode')->default('quantity'); // quantity, or posted when a journal was made
                $table->unsignedBigInteger('journal_entry_id')->nullable();
                $table->unsignedBigInteger('reversal_journal_id')->nullable();
                $table->string('request_token', 64)->nullable();
                $table->unsignedBigInteger('submitted_by')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedBigInteger('reversed_by')->nullable();
                $table->timestamp('reversed_at')->nullable();
                $table->string('reverse_reason', 500)->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->unique(['created_by', 'count_number']);
                $table->unique(['created_by', 'request_token']);
                $table->index(['created_by', 'status']);
            });
        }

        if (!Schema::hasTable('stock_count_lines')) {
            Schema::create('stock_count_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('stock_count_id')->constrained('stock_counts')->cascadeOnDelete();
                $table->unsignedBigInteger('product_id');
                $table->decimal('counted_quantity', 18, 4)->nullable(); // empty until counted
                $table->decimal('system_quantity', 18, 4)->nullable(); // stock on hand when the count was approved
                $table->decimal('difference', 18, 4)->default(0);
                $table->decimal('unit_cost', 18, 6)->nullable(); // empty when the cost is unknown
                $table->decimal('value', 18, 2)->nullable();
                $table->unsignedBigInteger('stock_movement_id')->nullable();
                $table->unsignedBigInteger('reversal_movement_id')->nullable();
                $table->string('notes', 500)->nullable();
                $table->timestamps();
                $table->unique(['stock_count_id', 'product_id']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'stock-counts', 'label' => $label, 'add_on' => 'ProductService']
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
    }
};
