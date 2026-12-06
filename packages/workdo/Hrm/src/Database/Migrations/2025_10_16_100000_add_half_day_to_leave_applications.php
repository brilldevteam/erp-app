<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('leave_applications')) {
            Schema::table('leave_applications', function (Blueprint $table) {
                if (!Schema::hasColumn('leave_applications', 'is_half_day')) {
                    $table->boolean('is_half_day')->default(false)->after('total_days');
                }
                if (!Schema::hasColumn('leave_applications', 'half_day_type')) {
                    $table->enum('half_day_type', ['before', 'after'])->nullable()->after('is_half_day');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leave_applications')) {
            Schema::table('leave_applications', function (Blueprint $table) {
                if (Schema::hasColumn('leave_applications', 'is_half_day')) {
                    $table->dropColumn('is_half_day');
                }
                if (Schema::hasColumn('leave_applications', 'half_day_type')) {
                    $table->dropColumn('half_day_type');
                }
            });
        }
    }
};
