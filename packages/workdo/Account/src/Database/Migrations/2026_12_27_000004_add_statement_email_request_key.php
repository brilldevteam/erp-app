<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance G1 (Shakir #22): a unique request key on statement emails, so two clicks at the same moment create one
 * email. The key is a hash of company, customer, period, recipient and a 10-minute window.
 */
return new class extends Migration
{
    public function up(): void
    {
        MigrationGuard::requireTable('statement_email_logs');
        if (MigrationGuard::expectColumn('statement_email_logs', 'request_key', 'varchar(64) YES -')) {
            return;
        }
        Schema::table('statement_email_logs', function (Blueprint $table) {
            $table->string('request_key', 64)->nullable()->after('status');
            $table->unique('request_key', 'statement_email_request_once');
        });
    }

    public function down(): void
    {
        MigrationGuard::refuseDropWithData('statement_email_logs', 'request_key');
        if (Schema::hasColumn('statement_email_logs', 'request_key')) {
            Schema::table('statement_email_logs', function (Blueprint $table) {
                $table->dropUnique('statement_email_request_once');
                $table->dropColumn('request_key');
            });
        }
    }
};
