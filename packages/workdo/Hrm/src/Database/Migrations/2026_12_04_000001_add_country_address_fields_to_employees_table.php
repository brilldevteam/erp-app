<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('employees') || Schema::hasColumn('employees', 'country_code')) {
            return;
        }

        Schema::table('employees', function (Blueprint $table) {
            $table->string('country_code', 2)->nullable()->after('country');
            $table->string('zone_number', 20)->nullable()->after('postal_code');
            $table->string('street_number', 20)->nullable()->after('zone_number');
            $table->string('building_number', 20)->nullable()->after('street_number');
            $table->string('street_name')->nullable()->after('building_number');
            $table->string('district')->nullable()->after('street_name');
            $table->string('secondary_number', 20)->nullable()->after('district');
            $table->string('qid_number', 11)->nullable()->after('secondary_number');
            $table->string('saudi_identity_number', 10)->nullable()->after('qid_number');
        });

        // Countries typed by hand before the dropdown existed.
        DB::table('employees')->whereRaw('LOWER(TRIM(country)) = ?', ['qatar'])->update(['country_code' => 'QA']);
        DB::table('employees')->whereRaw('LOWER(TRIM(country)) IN (?, ?)', ['saudi arabia', 'kingdom of saudi arabia'])->update(['country_code' => 'SA']);
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'country_code')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn([
                    'country_code', 'zone_number', 'street_number', 'building_number', 'street_name',
                    'district', 'secondary_number', 'qid_number', 'saudi_identity_number',
                ]);
            });
        }
    }
};
