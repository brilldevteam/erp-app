<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sithari's review #6: a fixed asset records its supplier (a vendor of the same company)
 * and the purchase voucher number. Both are optional, so existing assets stay valid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            if (!Schema::hasColumn('assets', 'vendor_id')) {
                $table->unsignedBigInteger('vendor_id')->nullable()->after('category_id')->index();
            }
            if (!Schema::hasColumn('assets', 'purchase_voucher_no')) {
                $table->string('purchase_voucher_no', 100)->nullable()->after('vendor_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('assets', function (Blueprint $table) {
            if (Schema::hasColumn('assets', 'purchase_voucher_no')) {
                $table->dropColumn('purchase_voucher_no');
            }
            if (Schema::hasColumn('assets', 'vendor_id')) {
                $table->dropIndex(['vendor_id']);
                $table->dropColumn('vendor_id');
            }
        });
    }
};
