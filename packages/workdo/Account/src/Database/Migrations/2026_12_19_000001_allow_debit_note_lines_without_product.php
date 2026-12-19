<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A debit note that cancels a bill has the lines of the bill: also lines typed without a product, the account of
 * each line, and quantities with four decimals like the bill.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('debit_note_items', 'item_name')) {
            return;
        }
        Schema::table('debit_note_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->decimal('quantity', 18, 4)->change();
            $table->string('item_name')->nullable()->after('product_id');
            $table->text('description')->nullable()->after('item_name');
            $table->unsignedBigInteger('account_id')->nullable()->after('description');
        });
    }

    /** product_id and the quantity stay as they are: lines without a product or with four decimals would be lost. */
    public function down(): void
    {
        Schema::table('debit_note_items', fn (Blueprint $table) => $table->dropColumn(['item_name', 'description', 'account_id']));
    }
};
