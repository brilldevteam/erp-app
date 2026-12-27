<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D2c (PROVISIONAL): posting of prepayment and deferred revenue schedules. A schedule is activated
 * (locked) once; each journal it posts has a row here with a unique (company, schedule, period) key, so a month,
 * the deferral entry or the settlement is posted once only. Rerunnable; the down step refuses while postings exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!MigrationGuard::expectTable('period_schedule_postings', ['id', 'company_id', 'period_schedule_id', 'period', 'journal_date', 'amount', 'journal_id', 'creator_id', 'created_at', 'updated_at'])) {
            Schema::create('period_schedule_postings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('period_schedule_id');
                $table->string('period', 10);                         // YYYY-MM, 'deferral' or 'settle'
                $table->date('journal_date');
                $table->decimal('amount', 15, 2);
                $table->unsignedBigInteger('journal_id');
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->timestamps();
                $table->unique(['company_id', 'period_schedule_id', 'period'], 'period_schedule_postings_unique');
            });
        }
        MigrationGuard::requireTable('period_schedules');
        foreach (['activated_at' => ['timestamp', 'timestamp YES -'], 'activated_by' => ['unsignedBigInteger', 'bigint unsigned YES -'], 'settled_at' => ['timestamp', 'timestamp YES -']] as $column => [$type, $wanted]) {
            if (!MigrationGuard::expectColumn('period_schedules', $column, $wanted)) {
                Schema::table('period_schedules', fn (Blueprint $table) => $table->{$type}($column)->nullable());
            }
        }
        $permission = Permission::firstOrCreate(['name' => 'post-period-schedules', 'guard_name' => 'web'],
            ['module' => 'reports', 'label' => 'Post prepayment and deferred revenue schedules', 'add_on' => 'DoubleEntry']);
        $role = Role::where('name', 'company')->first();
        if ($role && !$role->hasPermissionTo($permission)) {
            $role->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('period_schedules', 'activated_at');
        MigrationGuard::refuseDropWithData('period_schedules', 'activated_by');
        MigrationGuard::refuseDropWithData('period_schedules', 'settled_at');
        if (Schema::hasTable('period_schedule_postings') && DB::table('period_schedule_postings')->exists()) {
            throw new RuntimeException('period_schedule_postings holds posted journals. They stay in the books; archive them before rolling back.');
        }
        Permission::where('name', 'post-period-schedules')->delete();
        foreach (['activated_at', 'activated_by', 'settled_at'] as $column) {
            if (Schema::hasColumn('period_schedules', $column)) {
                Schema::table('period_schedules', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
        Schema::dropIfExists('period_schedule_postings');
    }
};
