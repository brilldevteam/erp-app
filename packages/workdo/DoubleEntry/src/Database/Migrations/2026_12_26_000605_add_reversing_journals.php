<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D2d (PROVISIONAL): reversing manual journals. A draft manual journal may carry a reversal date;
 * posting it also posts its reversal on that date, in the same transaction (reversal_of_id, which already exists,
 * links the two). reversing_cancelled_at marks a pair cancelled with compensating journals.
 * Rerunnable; the down step refuses while a journal uses the columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['reverses_on' => 'date', 'reversing_cancelled_at' => 'timestamp'] as $column => $type) {
            if (!MigrationGuard::expectColumn('journal_entries', $column, $type.' YES -')) {
                Schema::table('journal_entries', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }
        $permission = Permission::firstOrCreate(['name' => 'manage-reversing-journals', 'guard_name' => 'web'],
            ['module' => 'reports', 'label' => 'Create and cancel reversing journals', 'add_on' => 'DoubleEntry']);
        $role = Role::where('name', 'company')->first();
        if ($role && !$role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('journal_entries', 'reversing_cancelled_at');
        if (Schema::hasColumn('journal_entries', 'reverses_on') && DB::table('journal_entries')->whereNotNull('reverses_on')->exists()) {
            throw new RuntimeException('Some journals have a reversal date. They stay in the books; archive them before rolling back.');
        }
        Permission::where('name', 'manage-reversing-journals')->delete();
        foreach (['reverses_on', 'reversing_cancelled_at'] as $column) {
            if (Schema::hasColumn('journal_entries', $column)) {
                Schema::table('journal_entries', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
