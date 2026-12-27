<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Schema review follow-up: company-scoped list queries and the unread-alert inbox query get explicit indexes. */
return new class extends Migration {
    public function up(): void
    {
        $add = function (string $table, array $columns, string $name) {
            if (Schema::hasTable($table) && !Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        };
        $add('hra_leave_handover_items', ['created_by', 'leave_application_id'], 'hra_handover_items_company_idx');
        $add('hra_leave_return_items', ['created_by', 'leave_application_id'], 'hra_return_items_company_idx');
        $add('hra_leave_alerts', ['created_by', 'recipient_user_id', 'read_at'], 'hra_leave_alerts_company_inbox_idx');
    }

    public function down(): void
    {
        foreach ([['hra_leave_handover_items', 'hra_handover_items_company_idx'], ['hra_leave_return_items', 'hra_return_items_company_idx'], ['hra_leave_alerts', 'hra_leave_alerts_company_inbox_idx']] as [$table, $name]) {
            if (Schema::hasTable($table) && Schema::hasIndex($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
