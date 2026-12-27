<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D4a (PROVISIONAL): CWIP capitalisation. Adds the capitalisation link to cwip_projects (in-service
 * date, journal, created asset, who and when) and the undo record (compensating journal, reason, who and when), plus
 * the permission capitalise-cwip. All columns are nullable; existing projects are untouched.
 * Rerunnable: a column that exists with an integer, date, string or timestamp type of the expected kind is kept;
 * any other type stops the migration. The down step refuses while any project has been capitalised.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['capitalise-cwip' => 'Capitalise CWIP projects and undo a capitalisation'];

    private const COLUMNS = [
        'in_service_date' => ['date'],
        'capitalisation_journal_id' => ['bigint', 'integer'],
        'asset_id' => ['bigint', 'integer'],
        'capitalised_amount' => ['decimal'],
        'capitalised_by' => ['bigint', 'integer'],
        'capitalised_at' => ['timestamp', 'datetime'],
        'undo_journal_id' => ['bigint', 'integer'],
        'undo_reason' => ['varchar', 'string'],
        'undone_by' => ['bigint', 'integer'],
        'undone_at' => ['timestamp', 'datetime'],
    ];

    public function up(): void
    {
        MigrationGuard::requireTable('cwip_projects');
        // Exact form of each column as this migration creates it; anything else stops the migration.
        $wanted = ['in_service_date' => 'date YES -', 'capitalised_amount' => 'decimal(15,2) YES -', 'undo_reason' => 'varchar(500) YES -',
            'capitalised_at' => 'timestamp YES -', 'undone_at' => 'timestamp YES -'];
        $missing = [];
        foreach (array_keys(self::COLUMNS) as $column) {
            if (!MigrationGuard::expectColumn('cwip_projects', $column, $wanted[$column] ?? 'bigint unsigned YES -')) {
                $missing[] = $column;
            }
        }
        if ($missing) {
            Schema::table('cwip_projects', function (Blueprint $table) use ($missing) {
                foreach ($missing as $column) {
                    match ($column) {
                        'in_service_date' => $table->date($column)->nullable(),
                        'capitalised_amount' => $table->decimal($column, 15, 2)->nullable(),
                        'undo_reason' => $table->string($column, 500)->nullable(),
                        'capitalised_at', 'undone_at' => $table->timestamp($column)->nullable(),
                        default => $table->unsignedBigInteger($column)->nullable(),
                    };
                }
                if (in_array('asset_id', $missing, true)) {
                    $table->index('asset_id');
                }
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
        MigrationGuard::refuseDropWithData('cwip_projects', 'in_service_date');
        MigrationGuard::refuseDropWithData('cwip_projects', 'capitalisation_journal_id');
        MigrationGuard::refuseDropWithData('cwip_projects', 'asset_id');
        MigrationGuard::refuseDropWithData('cwip_projects', 'capitalised_amount');
        MigrationGuard::refuseDropWithData('cwip_projects', 'capitalised_by');
        MigrationGuard::refuseDropWithData('cwip_projects', 'capitalised_at');
        MigrationGuard::refuseDropWithData('cwip_projects', 'undo_journal_id');
        MigrationGuard::refuseDropWithData('cwip_projects', 'undo_reason');
        MigrationGuard::refuseDropWithData('cwip_projects', 'undone_by');
        MigrationGuard::refuseDropWithData('cwip_projects', 'undone_at');
        if (Schema::hasColumn('cwip_projects', 'capitalisation_journal_id') && DB::table('cwip_projects')->whereNotNull('capitalisation_journal_id')->exists()) {
            throw new RuntimeException('Some CWIP projects have been capitalised. Their journals and assets must stay linked; do not roll back.');
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        $present = array_values(array_filter(array_keys(self::COLUMNS), fn ($c) => Schema::hasColumn('cwip_projects', $c)));
        if ($present) {
            Schema::table('cwip_projects', function (Blueprint $table) use ($present) {
                if (in_array('asset_id', $present, true)) {
                    $table->dropIndex(['asset_id']);
                }
                $table->dropColumn($present);
            });
        }
    }
};
