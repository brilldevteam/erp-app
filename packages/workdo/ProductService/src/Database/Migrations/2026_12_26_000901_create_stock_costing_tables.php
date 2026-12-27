<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 E1a (PROVISIONAL): inventory costing in shadow mode. `stock_valuation_layers` records every stock
 * change with its cost (null = unknown); `stock_costing_products` keeps the company-level average per product and is
 * the row locked before an average is read. Nothing reads these for reports or journals yet, and nothing is written
 * while `inventory_costing_enabled` is off. Additive only.
 */
return new class extends Migration
{
    private const LAYER_COLUMNS = ['id', 'created_by', 'product_id', 'warehouse_id', 'layer_date', 'event', 'source_type', 'source_id', 'source_line',
        'source_key', 'quantity', 'unknown_quantity', 'unit_cost', 'value', 'compensates_id', 'compensated_at', 'note', 'creator_id', 'created_at', 'updated_at'];

    private const PRODUCT_COLUMNS = ['id', 'created_by', 'product_id', 'known_quantity', 'known_value', 'unknown_quantity', 'created_at', 'updated_at'];

    public function up(): void
    {
        $this->guard('stock_valuation_layers', self::LAYER_COLUMNS) || Schema::create('stock_valuation_layers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('warehouse_id')->nullable();
            $table->date('layer_date');
            $table->string('event', 20);                       // in, out, transfer_out, transfer_in, compensation
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('source_line', 60)->nullable();
            $table->string('source_key', 191);                 // type:id:line:event:gN, unique per company
            $table->decimal('quantity', 15, 4);                // signed: + in, - out
            $table->decimal('unknown_quantity', 15, 4)->default(0); // part of quantity without a known cost (signed like quantity)
            $table->decimal('unit_cost', 15, 6)->nullable();   // known part only; null when nothing is known
            $table->decimal('value', 15, 2)->nullable();       // signed value of the known part
            $table->unsignedBigInteger('compensates_id')->nullable();
            $table->timestamp('compensated_at')->nullable();
            $table->string('note', 255)->nullable();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'source_key']);
            $table->index(['created_by', 'product_id', 'layer_date']);
            $table->index(['created_by', 'source_type', 'source_id']);
        });

        $this->guard('stock_costing_products', self::PRODUCT_COLUMNS) || Schema::create('stock_costing_products', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('product_id');
            $table->decimal('known_quantity', 15, 4)->default(0);
            $table->decimal('known_value', 15, 2)->default(0);
            $table->decimal('unknown_quantity', 15, 4)->default(0);
            $table->timestamps();
            $table->unique(['created_by', 'product_id']);
        });

        $permission = Permission::firstOrCreate(['name' => 'manage-inventory-costing', 'guard_name' => 'web'],
            ['module' => 'product_service', 'label' => 'Manage Inventory Costing', 'add_on' => 'ProductService']);
        $role = Role::where('name', 'company')->first();
        if ($role && !$role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
    }

    /** True when the table exists exactly as expected (rerun); throws when it exists with other columns. */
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
        MigrationGuard::refuseDropWithData('stock_costing_products');
        if (Schema::hasTable('stock_valuation_layers') && DB::table('stock_valuation_layers')->exists()) {
            throw new RuntimeException('stock_valuation_layers has cost history. Switch inventory costing off and clear it deliberately before rolling back.');
        }
        Schema::dropIfExists('stock_valuation_layers');
        Schema::dropIfExists('stock_costing_products');
        Permission::where('name', 'manage-inventory-costing')->delete();
    }
};
