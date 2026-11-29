<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('stock_movements') && !Schema::hasColumn('stock_movements', 'reason')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->string('reason', 50)->nullable()->after('movement_type');
                $table->text('notes')->nullable()->after('reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stock_movements', 'reason')) {
            Schema::table('stock_movements', function (Blueprint $table) {
                $table->dropColumn(['reason', 'notes']);
            });
        }
    }
};
