<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D3c (PROVISIONAL): manual cash-forecast assumptions (an expected receipt or payment with a date,
 * amount and label), per company. Data only: nothing is posted. They are shown in the cash-flow forecast as estimates.
 * Rerunnable: an existing table with the expected columns is kept; anything else stops the migration.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['manage-cash-forecast-assumptions' => 'Add and remove cash-forecast assumptions'];

    private const COLUMNS = ['id', 'company_id', 'expected_date', 'direction', 'amount', 'label', 'notes', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('cash_forecast_assumptions')) {
            $columns = Schema::getColumnListing('cash_forecast_assumptions');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('cash_forecast_assumptions already exists with different columns. Fix it by hand, then run the migration again.');
            }
        } else {
            Schema::create('cash_forecast_assumptions', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->date('expected_date');
                $table->string('direction', 3);
                $table->decimal('amount', 15, 2);
                $table->string('label', 191);
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['company_id', 'expected_date']);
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

    /** Assumptions are planning data, not financial history: rolling back removes them with the table. */
    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('cash_forecast_assumptions');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('cash_forecast_assumptions');
    }
};
