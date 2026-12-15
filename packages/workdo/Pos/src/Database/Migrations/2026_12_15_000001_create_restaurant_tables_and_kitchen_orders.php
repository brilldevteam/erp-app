<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Restaurant add-on of POS: dining tables, dine-in orders (kitchen orders) and their lines.
 * New tables only, nothing existing is changed. The final bill is still a normal POS sale (`pos_id`).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('pos_tables')) {
            Schema::create('pos_tables', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->unsignedSmallInteger('seats')->default(4);
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->index();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'name']);
            });
        }

        if (!Schema::hasTable('pos_kitchen_orders')) {
            Schema::create('pos_kitchen_orders', function (Blueprint $table) {
                $table->id();
                $table->string('order_number', 30);
                $table->unsignedBigInteger('pos_table_id')->nullable()->index();
                $table->string('status', 20)->default('open'); // open, paid, cancelled
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('pos_id')->nullable()->index(); // the POS sale that billed it
                $table->foreignId('creator_id')->nullable()->index();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->index(['created_by', 'status']);
            });
        }

        if (!Schema::hasTable('pos_kitchen_order_items')) {
            Schema::create('pos_kitchen_order_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('kitchen_order_id')->index();
                $table->unsignedBigInteger('product_id')->index();
                $table->unsignedInteger('quantity')->default(1);
                $table->string('notes', 255)->nullable();
                $table->string('status', 20)->default('draft'); // draft, sent, preparing, ready, served, cancelled
                $table->timestamp('sent_at')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->index(['created_by', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_kitchen_order_items');
        Schema::dropIfExists('pos_kitchen_orders');
        Schema::dropIfExists('pos_tables');
    }
};
