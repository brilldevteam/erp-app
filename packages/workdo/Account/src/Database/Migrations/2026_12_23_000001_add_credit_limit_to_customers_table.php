<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Shakir Step 5 stage S8 (PROVISIONAL): customer credit limit in the company's base currency. Nullable and left
 * empty for every existing customer: empty means "not set"; 0 is a real limit of zero. Nothing warns or blocks
 * on it yet. The vendors.credit_limit leftover is not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('customers', 'credit_limit')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->decimal('credit_limit', 15, 2)->nullable()->after('payment_terms');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'credit_limit')) {
            Schema::table('customers', function (Blueprint $table) {
                $table->dropColumn('credit_limit');
            });
        }
    }
};
