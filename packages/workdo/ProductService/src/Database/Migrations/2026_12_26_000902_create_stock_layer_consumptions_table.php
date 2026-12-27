<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2 E1b (PROVISIONAL): which inflow layers each outflow used, oldest first. Attribution only: values stay
 * the company moving average. A receipt's remaining units are its known quantity less its active consumptions, which
 * lets a later bill split its price difference between units still held and units already sold (plan section 12.5).
 * Additive only; nothing is written while `inventory_costing_enabled` is off.
 */
return new class extends Migration
{
    private const COLUMNS = ['id', 'created_by', 'out_layer_id', 'in_layer_id', 'quantity', 'reversed_at', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('stock_layer_consumptions')) {
            $columns = Schema::getColumnListing('stock_layer_consumptions');
            $expected = self::COLUMNS;
            sort($columns);
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('stock_layer_consumptions exists with unexpected columns: '.implode(', ', $columns));
            }

            return;
        }

        Schema::create('stock_layer_consumptions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('out_layer_id');
            $table->unsignedBigInteger('in_layer_id');
            $table->decimal('quantity', 15, 4);
            $table->timestamp('reversed_at')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'out_layer_id']);
            $table->index(['created_by', 'in_layer_id']);
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('stock_layer_consumptions') && DB::table('stock_layer_consumptions')->exists()) {
            throw new RuntimeException('stock_layer_consumptions has cost history. Switch inventory costing off and clear it deliberately before rolling back.');
        }
        Schema::dropIfExists('stock_layer_consumptions');
    }
};
