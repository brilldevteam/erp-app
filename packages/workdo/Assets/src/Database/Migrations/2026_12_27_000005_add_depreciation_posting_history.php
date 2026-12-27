<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * G2 (Shakir #38 activation): depreciation postings become history. Each row keeps the inputs it was posted with
 * (schedule, cost, category, cost centre, both accounts), a reversed month keeps its row with the reversal journal,
 * and a generated active_key (asset-month while not reversed, else null) replaces the old unique (asset, month), so
 * a reversed month can be posted again but never twice at the same time. Adds the reverse-asset-depreciation
 * permission. Existing rows are kept; their new columns stay empty.
 */
return new class extends Migration
{
    private const TABLE = 'asset_depreciation_postings';

    private const COLUMNS = [
        'depreciation_id' => ['bigint unsigned YES -', null],
        'cost' => ['decimal(15,2) YES -', null],
        'category_id' => ['bigint unsigned YES -', null],
        'cost_centre_id' => ['bigint unsigned YES -', null],
        'expense_account_id' => ['bigint unsigned YES -', null],
        'accumulated_account_id' => ['bigint unsigned YES -', null],
        'reversed_at' => ['timestamp YES -', null],
        'reversal_journal_id' => ['bigint unsigned YES -', 'journal_entries.id'],
        'reversed_by' => ['bigint unsigned YES -', 'users.id'],
        'reversal_reason' => ['varchar(255) YES -', null],
        'active_key' => ['varchar(40) YES -', null],
    ];

    public function up(): void
    {
        MigrationGuard::requireTable(self::TABLE);
        $has = [];
        foreach (self::COLUMNS as $column => [$type, $references]) {
            $has[$column] = MigrationGuard::expectColumn(self::TABLE, $column, $type, $references);
        }
        $count = count(array_filter($has));
        if ($count !== 0 && $count !== count($has)) {
            throw new RuntimeException(self::TABLE.' has only some of the depreciation history columns; check it before migrating.');
        }

        if ($count === 0) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->unsignedBigInteger('depreciation_id')->nullable()->after('month');
                $table->decimal('cost', 15, 2)->nullable()->after('depreciation_id');
                $table->unsignedBigInteger('category_id')->nullable()->after('cost');
                $table->unsignedBigInteger('cost_centre_id')->nullable()->after('category_id');
                $table->unsignedBigInteger('expense_account_id')->nullable()->after('cost_centre_id');
                $table->unsignedBigInteger('accumulated_account_id')->nullable()->after('expense_account_id');
                $table->timestamp('reversed_at')->nullable()->after('journal_entry_id');
                $table->foreignId('reversal_journal_id')->nullable()->after('reversed_at')->constrained('journal_entries')->restrictOnDelete();
                $table->foreignId('reversed_by')->nullable()->after('reversal_journal_id')->constrained('users')->nullOnDelete();
                $table->string('reversal_reason', 255)->nullable()->after('reversed_by');
                $table->string('active_key', 40)->nullable()->storedAs("IF(reversed_at IS NULL, CONCAT(asset_id, '-', month), NULL)")->after('reversal_reason');
            });
        }

        if (!$this->hasIndex('asset_depreciation_active')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique('active_key', 'asset_depreciation_active'));
        }
        if (!$this->hasIndex('asset_depreciation_asset_month')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->index(['asset_id', 'month'], 'asset_depreciation_asset_month'));
        }
        if ($this->hasIndex('asset_depreciation_once')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropUnique('asset_depreciation_once'));
        }

        $permission = Permission::firstOrCreate(['name' => 'reverse-asset-depreciation', 'guard_name' => 'web'],
            ['module' => 'assets', 'label' => 'Reverse Asset Depreciation', 'add_on' => 'Assets']);
        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        // Never lose history on rollback: stop while any row was reversed or holds its posting inputs.
        MigrationGuard::refuseDropWithData(self::TABLE, 'reversed_at');
        MigrationGuard::refuseDropWithData(self::TABLE, 'depreciation_id');
        Permission::where('name', 'reverse-asset-depreciation')->delete();
        if (!$this->hasIndex('asset_depreciation_once')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->unique(['asset_id', 'month'], 'asset_depreciation_once'));
        }
        if ($this->hasIndex('asset_depreciation_asset_month')) {
            Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropIndex('asset_depreciation_asset_month'));
        }
        if (Schema::hasColumn(self::TABLE, 'active_key')) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique('asset_depreciation_active');
                $table->dropColumn('active_key');
                $table->dropConstrainedForeignId('reversed_by');
                $table->dropConstrainedForeignId('reversal_journal_id');
                $table->dropColumn(['depreciation_id', 'cost', 'category_id', 'cost_centre_id', 'expense_account_id', 'accumulated_account_id', 'reversed_at', 'reversal_reason']);
            });
        }
    }

    private function hasIndex(string $name): bool
    {
        return DB::table('information_schema.statistics')->where('table_schema', DB::raw('database()'))
            ->where('table_name', self::TABLE)->where('index_name', $name)->exists();
    }
};
