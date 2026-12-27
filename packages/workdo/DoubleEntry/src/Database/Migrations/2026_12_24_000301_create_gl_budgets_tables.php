<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2, Planning stage B1a (Shakir #47, #48, #64): GL budgets and forecasts.
 * A budget line is one GL account for one month, optionally for one cost centre. Actuals always come from
 * posted journal lines; nothing here posts. The older BudgetPlanner add-on tables are not touched.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-gl-budgets' => 'Manage Budgets',
        'approve-gl-budgets' => 'Approve Budgets',
    ];

    private const BUDGET_COLUMNS = ['id', 'created_by', 'name', 'kind', 'source_budget_id', 'fiscal_year_start', 'status',
        'approved_by', 'approved_at', 'last_edited_by', 'creator_id', 'created_at', 'updated_at'];

    private const LINE_COLUMNS = ['id', 'gl_budget_id', 'account_id', 'month', 'cost_centre_id', 'amount', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('gl_budgets')) {
            $this->assertColumns('gl_budgets', self::BUDGET_COLUMNS);
        } else {
            Schema::create('gl_budgets', function (Blueprint $table) {
                $table->id();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->string('name', 120);
                $table->string('kind', 10)->default('budget'); // budget | forecast
                $table->foreignId('source_budget_id')->nullable()->constrained('gl_budgets')->nullOnDelete();
                $table->date('fiscal_year_start');
                $table->string('status', 10)->default('draft'); // draft | approved | archived
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->foreignId('last_edited_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['created_by', 'status']);
            });
        }

        if (Schema::hasTable('gl_budget_lines')) {
            $this->assertColumns('gl_budget_lines', self::LINE_COLUMNS);
        } else {
            Schema::create('gl_budget_lines', function (Blueprint $table) {
                $table->id();
                $table->foreignId('gl_budget_id')->constrained('gl_budgets')->cascadeOnDelete();
                $table->foreignId('account_id')->constrained('chart_of_accounts')->restrictOnDelete();
                $table->char('month', 7); // YYYY-MM
                $table->foreignId('cost_centre_id')->nullable()->constrained('cost_centres')->restrictOnDelete();
                $table->decimal('amount', 15, 2);
                $table->timestamps();
                $table->index(['gl_budget_id', 'month']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'budgets', 'label' => $label, 'add_on' => 'DoubleEntry']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('gl_budget_lines');
        MigrationGuard::refuseDropWithData('gl_budgets');
        Schema::dropIfExists('gl_budget_lines');
        Schema::dropIfExists('gl_budgets');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }

    /** A rerun is only allowed when the table is exactly what this migration creates; anything else stops it. */
    private function assertColumns(string $table, array $expected): void
    {
        $actual = Schema::getColumnListing($table);
        sort($actual);
        sort($expected);
        // 2026_12_24_000302 later adds gl_budget_lines.actual_locked_at; a rerun after it accepts that one column.
        $withSnapshot = $expected;
        if ($table === 'gl_budget_lines') {
            $withSnapshot[] = 'actual_locked_at';
            sort($withSnapshot);
        }
        if ($actual !== $expected && $actual !== $withSnapshot) {
            throw new RuntimeException("Table {$table} exists with unexpected columns; resolve it by hand before migrating.");
        }
    }
};
