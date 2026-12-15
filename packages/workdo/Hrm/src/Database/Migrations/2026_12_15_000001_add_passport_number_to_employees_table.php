<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees') && !Schema::hasColumn('employees', 'passport_number')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->string('passport_number', 20)->nullable()->after('employment_type');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'passport_number')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('passport_number');
            });
        }
    }
};
