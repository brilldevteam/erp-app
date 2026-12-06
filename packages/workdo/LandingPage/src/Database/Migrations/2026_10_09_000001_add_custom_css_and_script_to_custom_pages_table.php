<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('custom_pages') && !Schema::hasColumn('custom_pages', 'custom_css')) {
            Schema::table('custom_pages', function (Blueprint $table) {
                $table->longText('custom_css')->nullable()->after('content');
                $table->longText('custom_script')->nullable()->after('custom_css');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('custom_pages', 'custom_css')) {
            Schema::table('custom_pages', function (Blueprint $table) {
                $table->dropColumn(['custom_css', 'custom_script']);
            });
        }
    }
};
