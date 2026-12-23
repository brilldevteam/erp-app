<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S2 (PROVISIONAL): accrual, prepayment and deferred-revenue schedules. A schedule
 * spreads one source line over months and shows the journals it would post. Preview only: nothing is
 * posted, and existing journals and statements are not affected. The months are computed, not stored.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-period-schedules' => 'Manage Accrual and Deferral Schedules',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('period_schedules')) {
            Schema::create('period_schedules', function (Blueprint $table) {
                $table->id();
                $table->string('number', 30);
                $table->string('type', 20);                          // accrual, prepayment, deferred_revenue
                $table->string('source_type', 30);                   // purchase_order, purchase_invoice, sales_invoice
                $table->unsignedBigInteger('source_id');
                $table->unsignedBigInteger('source_line_id');
                $table->decimal('source_amount', 15, 2);             // the line's base amount when the schedule was saved
                $table->decimal('amount', 15, 2);
                $table->date('start_date');
                $table->date('end_date');
                $table->string('method', 20);                        // daily or equal_months
                $table->unsignedBigInteger('balance_account_id')->nullable();
                $table->unsignedBigInteger('pl_account_id')->nullable();
                $table->string('status', 20)->default('active');     // active or cancelled
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'number']);
                $table->index(['created_by', 'source_type', 'source_line_id']);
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
        Schema::dropIfExists('period_schedules');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
