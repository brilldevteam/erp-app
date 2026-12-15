<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A certified progress claim can be turned into one draft sales invoice; this is the link. Additive, nullable. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('project_claims') && !Schema::hasColumn('project_claims', 'sales_invoice_id')) {
            Schema::table('project_claims', function (Blueprint $table) {
                $table->unsignedBigInteger('sales_invoice_id')->nullable()->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_claims', 'sales_invoice_id')) {
            Schema::table('project_claims', fn (Blueprint $t) => $t->dropColumn('sales_invoice_id'));
        }
    }
};
