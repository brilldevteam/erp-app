<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                // Drop the old datetime columns if they exist
                if (Schema::hasColumn('attendances', 'clock_in')) {
                    $table->dropColumn('clock_in');
                }
                if (Schema::hasColumn('attendances', 'clock_out')) {
                    $table->dropColumn('clock_out');
                }
                
                // Add new time columns
                $table->time('clock_in')->nullable()->after('date');
                $table->time('clock_out')->nullable()->after('clock_in');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (Schema::hasColumn('attendances', 'clock_in')) {
                    $table->dropColumn('clock_in');
                }
                if (Schema::hasColumn('attendances', 'clock_out')) {
                    $table->dropColumn('clock_out');
                }
                
                $table->dateTime('clock_in')->nullable()->after('date');
                $table->dateTime('clock_out')->nullable()->after('clock_in');
            });
        }
    }
};
