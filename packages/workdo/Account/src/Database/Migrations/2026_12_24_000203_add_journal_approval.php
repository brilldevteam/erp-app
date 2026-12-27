<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2, stage C3 (Shakir #7): optional approval of manual journals before posting. Off by default (setting
 * journal_approval_enabled). Existing journals keep approved_by empty; posted ones are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Run again: existing columns must be exactly these, otherwise the migration stops.
        $has = [MigrationGuard::expectColumn('journal_entries', 'approved_by', 'bigint unsigned YES -', 'users.id'),
            MigrationGuard::expectColumn('journal_entries', 'approved_at', 'timestamp YES -')];
        if ($has === [true, false] || $has === [false, true]) {
            throw new RuntimeException('journal_entries has only one of approved_by and approved_at; check it before migrating.');
        }
        if ($has === [false, false]) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->foreignId('approved_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable()->after('approved_by');
            });
        }
        // Who last changed a draft: that person may not approve it either (maker-checker).
        if (!MigrationGuard::expectColumn('journal_entries', 'last_edited_by', 'bigint unsigned YES -', 'users.id')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->foreignId('last_edited_by')->nullable()->after('approved_at')->constrained('users')->nullOnDelete();
            });
        }

        $permission = Permission::firstOrCreate(['name' => 'approve-journal-entries', 'guard_name' => 'web'],
            ['module' => 'journal-entries', 'label' => 'Approve Journal Entries', 'add_on' => 'Account']);
        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        // Approval history is kept: the rollback stops while any journal carries an approval or an editor.
        MigrationGuard::refuseDropWithData('journal_entries', 'approved_by');
        MigrationGuard::refuseDropWithData('journal_entries', 'last_edited_by');
        Permission::where('name', 'approve-journal-entries')->delete();
        if (Schema::hasColumn('journal_entries', 'last_edited_by')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropConstrainedForeignId('last_edited_by');
            });
        }
        if (Schema::hasColumn('journal_entries', 'approved_by')) {
            Schema::table('journal_entries', function (Blueprint $table) {
                $table->dropConstrainedForeignId('approved_by');
                $table->dropColumn('approved_at');
            });
        }
    }
};
