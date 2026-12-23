<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S12 (PROVISIONAL): cash-flow forecast switch right, and scheduled report emails as
 * configuration and preview only. Nothing is sent or queued: live has no verified queue worker.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-cash-forecast' => 'Manage Cash-Flow Forecast (preview)',
        'manage-report-schedules' => 'Manage Scheduled Report Emails (preview, not sent)',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('report_schedules')) {
            Schema::create('report_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->string('report', 100);
                $table->string('period', 30);             // previous_month, month_to_date, previous_week, year_to_date, run_date
                $table->string('frequency', 20);          // daily, weekly, monthly
                $table->unsignedTinyInteger('run_day')->nullable();   // weekday 1-7 or day of month 1-28
                $table->json('recipient_ids');            // users of the same company; checked again at delivery time
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['created_by', 'is_active']);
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
        Schema::dropIfExists('report_schedules');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
