<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Employee nationality (ISO 3166-1 alpha-2 code), data only. Nullable and left empty for every existing
 * employee: it is not filled in from the address country, the passport or the QID. Shakir Step 5 stage S6
 * (pension preview) reads it to find the staff in scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('employees', 'nationality_code')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->char('nationality_code', 2)->nullable()->after('country_code');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('employees', 'nationality_code')) {
            Schema::table('employees', function (Blueprint $table) {
                $table->dropColumn('nationality_code');
            });
        }
    }
};
