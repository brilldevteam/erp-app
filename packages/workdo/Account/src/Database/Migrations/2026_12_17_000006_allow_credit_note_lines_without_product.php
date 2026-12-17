<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A credit note that cancels an invoice has the lines of the invoice, also those typed as text without a product. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('credit_note_items', 'item_name')) {
            return;
        }
        Schema::table('credit_note_items', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->nullable()->change();
            $table->string('item_name')->nullable()->after('product_id');
            $table->text('description')->nullable()->after('item_name');
        });
    }

    /** product_id stays nullable: lines without a product would be lost. */
    public function down(): void
    {
        Schema::table('credit_note_items', fn (Blueprint $table) => $table->dropColumn(['item_name', 'description']));
    }
};
