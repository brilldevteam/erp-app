<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recipes use fractions of a stock unit (44 g of coffee = 0.044 kg), so stock needs more than 2 decimals.
        if (Schema::hasTable('warehouse_stocks')) {
            DB::statement('ALTER TABLE warehouse_stocks MODIFY quantity DECIMAL(15,4) NOT NULL DEFAULT 0');
        }

        if (!Schema::hasTable('recipes')) {
            Schema::create('recipes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');          // the menu item that is sold
                $table->decimal('yield_quantity', 15, 4)->default(1); // portions made by one run of the recipe
                $table->boolean('is_active')->default(true);
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->index();
                $table->foreignId('created_by')->nullable()->index();
                $table->timestamps();

                $table->unique(['product_id', 'created_by'], 'recipes_product_tenant_unique');
                $table->foreign('product_id')->references('id')->on('product_service_items')->onDelete('cascade');
            });
        }

        if (!Schema::hasTable('recipe_items')) {
            Schema::create('recipe_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('recipe_id');
                $table->unsignedBigInteger('ingredient_id');       // the raw material that is used
                $table->decimal('quantity', 15, 4);
                $table->string('unit', 20);                        // g, kg, ml, L, Units ...
                $table->decimal('waste_percent', 5, 2)->default(0);
                $table->timestamps();

                $table->foreign('recipe_id')->references('id')->on('recipes')->onDelete('cascade');
                $table->foreign('ingredient_id')->references('id')->on('product_service_items')->onDelete('restrict');
            });
        }

        if (!Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('product_id');          // the item whose stock moved (raw material)
                $table->unsignedBigInteger('warehouse_id');
                $table->decimal('quantity', 15, 4);                // negative = consumed, positive = added back
                $table->decimal('unit_cost', 15, 6)->default(0);
                $table->decimal('total_cost', 15, 4)->default(0);  // always positive cost of the movement size
                $table->string('movement_type', 30);               // pos_sale, pos_void ...
                $table->string('reference_type', 50)->nullable();
                $table->unsignedBigInteger('reference_id')->nullable();
                $table->unsignedBigInteger('source_product_id')->nullable(); // the menu item sold
                $table->decimal('source_quantity', 15, 4)->nullable();       // how many were sold
                $table->date('movement_date');
                $table->foreignId('creator_id')->nullable()->index();
                $table->foreignId('created_by')->nullable()->index();
                $table->timestamps();

                $table->index(['created_by', 'movement_date'], 'stock_movements_tenant_date_index');
                $table->index(['reference_type', 'reference_id'], 'stock_movements_reference_index');
                $table->foreign('product_id')->references('id')->on('product_service_items')->onDelete('cascade');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('recipe_items');
        Schema::dropIfExists('recipes');
    }
};
