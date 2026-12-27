<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * G3 payroll posting (PROVISIONAL, Shakir #52; docs/plans/finance-g3-payroll-plan.md).
 * - payroll_entries: snapshot of the department and cost centre at posting, and the accrual and payment journals.
 * - employees: WPS visa ID and bank short name (both nullable, never inferred).
 * - payroll_provision_openings: approved opening gratuity provision per employee.
 * - payroll_accrual_runs (+ lines): monthly gratuity and employer pension runs, one active run per kind and month.
 * - wps_exports: audit of each SIF export (row count, total and SHA-256 only, never the file).
 * Every existing row stays as it is. Rerunnable only when the schema is exactly as expected; the down step refuses
 * once financial rows exist.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-payroll-posting' => 'Manage Payroll Posting Settings',
        'post-payroll-accruals' => 'Post Gratuity and Pension Accruals',
        'reverse-payroll-accruals' => 'Reverse Gratuity and Pension Accruals',
        'export-wps-file' => 'Export the WPS Salary Information File',
    ];

    private const ENTRY_COLUMNS = [
        'posted_department_id' => 'bigint unsigned YES -',
        'posted_cost_centre_id' => 'bigint unsigned YES -',
        'accrual_journal_id' => 'bigint unsigned YES -',
        'payment_journal_id' => 'bigint unsigned YES -',
    ];

    private const EMPLOYEE_COLUMNS = ['visa_id' => 'varchar(12) YES -', 'wps_bank_code' => 'varchar(4) YES -'];

    private const TABLES = [
        'payroll_provision_openings' => ['id', 'created_by', 'employee_id', 'amount', 'as_of', 'note', 'set_by', 'created_at', 'updated_at'],
        'payroll_accrual_runs' => ['id', 'created_by', 'kind', 'month', 'journal_entry_id', 'amount', 'employees', 'blocked', 'settings',
            'reversed_at', 'reversal_journal_id', 'reversed_by', 'reversal_reason', 'active_key', 'creator_id', 'created_at', 'updated_at'],
        'payroll_accrual_lines' => ['id', 'run_id', 'employee_id', 'payroll_entry_id', 'department_id', 'cost_centre_id', 'base', 'target',
            'previous', 'amount', 'snapshot', 'created_at', 'updated_at'],
        'wps_exports' => ['id', 'created_by', 'payroll_id', 'file_name', 'sif_version', 'records', 'total', 'sha256', 'exported_by', 'created_at', 'updated_at'],
    ];

    public function up(): void
    {
        MigrationGuard::requireTable('payroll_entries');
        MigrationGuard::requireTable('employees');

        $this->addColumns('payroll_entries', self::ENTRY_COLUMNS, function (Blueprint $t, string $c) {
            $t->unsignedBigInteger($c)->nullable()->index();
        });
        $this->addColumns('employees', self::EMPLOYEE_COLUMNS, function (Blueprint $t, string $c) {
            $t->string($c, $c === 'visa_id' ? 12 : 4)->nullable();
        });

        foreach (self::TABLES as $table => $expected) {
            if (Schema::hasTable($table)) {
                if (!MigrationGuard::expectTable($table, $expected)) {
                    throw new RuntimeException("$table exists with unexpected columns. Fix it by hand, then run the migration again.");
                }
                continue;
            }
            $this->{'create_'.$table}();
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'hrm', 'label' => $label, 'add_on' => 'DoubleEntry']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    /** All columns are added together, or the existing ones must already have exactly the expected type. */
    private function addColumns(string $table, array $columns, Closure $add): void
    {
        $present = array_filter(array_keys($columns), fn ($c) => Schema::hasColumn($table, $c));
        if ($present === []) {
            Schema::table($table, function (Blueprint $t) use ($columns, $add) {
                foreach (array_keys($columns) as $c) {
                    $add($t, $c);
                }
            });

            return;
        }
        foreach ($columns as $c => $type) {
            if (!MigrationGuard::expectColumn($table, $c, $type)) {
                throw new RuntimeException("$table.$c is missing or has another type. Fix it by hand, then run the migration again.");
            }
        }
    }

    private function create_payroll_provision_openings(): void
    {
        Schema::create('payroll_provision_openings', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('employee_id');   // the employee's user id, as on payroll_entries
            $t->decimal('amount', 14, 2);
            $t->date('as_of');
            $t->string('note', 255)->nullable();
            $t->unsignedBigInteger('set_by')->nullable();
            $t->timestamps();
            $t->unique(['created_by', 'employee_id'], 'payroll_opening_once');
        });
    }

    private function create_payroll_accrual_runs(): void
    {
        Schema::create('payroll_accrual_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('created_by');
            $t->string('kind', 10);                  // gratuity | pension
            $t->char('month', 7);                    // YYYY-MM
            $t->unsignedBigInteger('journal_entry_id')->nullable();
            $t->decimal('amount', 14, 2)->default(0);
            $t->unsignedInteger('employees')->default(0);
            $t->json('blocked')->nullable();
            $t->json('settings')->nullable();
            $t->timestamp('reversed_at')->nullable();
            $t->unsignedBigInteger('reversal_journal_id')->nullable();
            $t->unsignedBigInteger('reversed_by')->nullable();
            $t->string('reversal_reason', 255)->nullable();
            $t->string('active_key', 40)->nullable()->storedAs("IF(reversed_at IS NULL, CONCAT(created_by, '-', kind, '-', month), NULL)");
            $t->unsignedBigInteger('creator_id')->nullable();
            $t->timestamps();
            $t->unique('active_key', 'payroll_accrual_active');
            $t->index(['created_by', 'kind', 'month'], 'payroll_accrual_company_month');
            $t->foreign('journal_entry_id')->references('id')->on('journal_entries')->restrictOnDelete();
            $t->foreign('reversal_journal_id')->references('id')->on('journal_entries')->restrictOnDelete();
        });
    }

    private function create_payroll_accrual_lines(): void
    {
        Schema::create('payroll_accrual_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('run_id')->constrained('payroll_accrual_runs')->restrictOnDelete();
            $t->unsignedBigInteger('employee_id');
            $t->unsignedBigInteger('payroll_entry_id')->nullable()->index();
            $t->unsignedBigInteger('department_id')->nullable();
            $t->unsignedBigInteger('cost_centre_id')->nullable();
            $t->decimal('base', 14, 2)->nullable();
            $t->decimal('target', 14, 2)->nullable();
            $t->decimal('previous', 14, 2)->nullable();
            $t->decimal('amount', 14, 2);
            $t->json('snapshot')->nullable();
            $t->timestamps();
            $t->index('employee_id');
        });
    }

    private function create_wps_exports(): void
    {
        Schema::create('wps_exports', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('created_by');
            $t->unsignedBigInteger('payroll_id');
            $t->string('file_name', 80);
            $t->string('sif_version', 35)->nullable();
            $t->unsignedInteger('records');
            $t->decimal('total', 18, 2);
            $t->char('sha256', 64);
            $t->unsignedBigInteger('exported_by');
            $t->timestamps();
            $t->index(['created_by', 'payroll_id']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_accrual_runs', 'payroll_provision_openings', 'wps_exports'] as $table) {
            MigrationGuard::refuseDropWithData($table);
        }
        MigrationGuard::refuseDropWithData('payroll_entries', 'accrual_journal_id');
        MigrationGuard::refuseDropWithData('employees', 'visa_id');
        MigrationGuard::refuseDropWithData('employees', 'wps_bank_code');
        foreach (['payroll_accrual_lines', 'payroll_accrual_runs', 'payroll_provision_openings', 'wps_exports'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('payroll_entries', function (Blueprint $t) {
            foreach (array_keys(self::ENTRY_COLUMNS) as $c) {
                if (Schema::hasColumn('payroll_entries', $c)) {
                    $t->dropIndex([$c]);
                    $t->dropColumn($c);
                }
            }
        });
        Schema::table('employees', fn (Blueprint $t) => $t->dropColumn(array_keys(self::EMPLOYEE_COLUMNS)));
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
