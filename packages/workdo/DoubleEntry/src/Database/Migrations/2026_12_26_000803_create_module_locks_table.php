<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D4c (PROVISIONAL): module locks (Zoho transaction locking). One row per company and module with the
 * date the module is locked up to and the reason; unlocking clears the date and keeps the unlock reason. Every change
 * is in the audit trail. Nothing is locked by this migration, and locks only apply while module_locks_enabled is on.
 * Rerunnable: an existing table with exactly the expected columns is kept; anything else stops the migration.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['manage-module-locks' => 'Lock and unlock modules up to a date'];

    private const COLUMNS = ['id', 'company_id', 'module', 'locked_through', 'reason', 'locked_by', 'locked_at', 'unlock_reason', 'unlocked_by', 'unlocked_at', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('module_locks')) {
            $columns = Schema::getColumnListing('module_locks');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('module_locks already exists with different columns. Fix it by hand, then run the migration again.');
            }
        } else {
            Schema::create('module_locks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->string('module', 20);
                $table->date('locked_through')->nullable();
                $table->string('reason', 500)->nullable();
                $table->unsignedBigInteger('locked_by')->nullable();
                $table->timestamp('locked_at')->nullable();
                $table->string('unlock_reason', 500)->nullable();
                $table->unsignedBigInteger('unlocked_by')->nullable();
                $table->timestamp('unlocked_at')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'module']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'reports', 'label' => $label, 'add_on' => 'DoubleEntry']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('module_locks');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('module_locks');
    }
};
