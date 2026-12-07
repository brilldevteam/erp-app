<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('appointment_callbacks') && !Schema::hasColumn('appointment_callbacks', 'cancel_description')) {
            Schema::table('appointment_callbacks', function (Blueprint $table) {
                $table->longText('cancel_description')->nullable()->after('end_time');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('appointment_callbacks', 'cancel_description')) {
            Schema::table('appointment_callbacks', function (Blueprint $table) {
                $table->dropColumn('cancel_description');
            });
        }
    }
};
