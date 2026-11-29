<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pos') && !Schema::hasColumn('pos', 'void_reason')) {
            Schema::table('pos', function (Blueprint $table) {
                $table->string('void_reason', 255)->nullable();
                $table->timestamp('voided_at')->nullable();
                $table->unsignedBigInteger('voided_by')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('pos', 'void_reason')) {
            Schema::table('pos', function (Blueprint $table) {
                $table->dropColumn(['void_reason', 'voided_at', 'voided_by']);
            });
        }
    }
};
