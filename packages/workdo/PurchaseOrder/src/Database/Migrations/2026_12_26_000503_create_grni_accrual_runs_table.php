<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D1c (PROVISIONAL): month-end GRNI accrual runs. One active run per company and period end,
 * enforced by the database (active is 1 for a posted run and NULL once cancelled, so cancelled runs never clash).
 * Rerunnable: an existing table with the expected columns is kept; anything else stops the migration.
 * The down step refuses while the table holds posted runs, so financial history is never dropped.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['post-grni-accrual' => 'Post and cancel the month-end GRNI accrual'];

    private const COLUMNS = ['id', 'company_id', 'period_end', 'reversal_date', 'journal_id', 'reversal_journal_id', 'cancel_journal_id', 'cancel_reversal_journal_id',
        'total', 'lines', 'status', 'active', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('grni_accrual_runs')) {
            $columns = Schema::getColumnListing('grni_accrual_runs');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('grni_accrual_runs already exists with different columns. Fix it by hand, then run the migration again.');
            }
        } else {
            Schema::create('grni_accrual_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->date('period_end');
                $table->date('reversal_date');
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->unsignedBigInteger('reversal_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_reversal_journal_id')->nullable();
                $table->decimal('total', 15, 2)->default(0);
                $table->json('lines')->nullable();
                $table->string('status', 20)->default('posted');
                $table->boolean('active')->nullable()->default(true);
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->unique(['company_id', 'period_end', 'active'], 'grni_accrual_runs_one_active');
                $table->index(['company_id', 'status']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'purchases', 'label' => $label, 'add_on' => 'PurchaseOrder']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('grni_accrual_runs') && DB::table('grni_accrual_runs')->exists()) {
            throw new RuntimeException('grni_accrual_runs holds accrual runs with journals. Cancel and archive them before rolling back.');
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('grni_accrual_runs');
    }
};
