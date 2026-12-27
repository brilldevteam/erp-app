<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            // The names behind the ids of a record as they were at the time of the change. Older records stay without them.
            $table->json('labels')->nullable()->after('new_values');
            // For the user filter of the report and its list of users.
            $table->index(['company_id', 'user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('audit_logs', function (Blueprint $table) {
            $table->dropIndex(['company_id', 'user_id', 'created_at']);
            $table->dropColumn('labels');
        });
    }
};
