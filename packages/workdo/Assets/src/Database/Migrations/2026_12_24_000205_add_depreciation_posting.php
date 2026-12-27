<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2, stage C5 (Shakir #38): monthly depreciation journals. Adds the two GL accounts per asset category
 * (as Odoo asset models and Zoho asset types carry them) and one posting row per asset and month, so a month is never
 * posted twice. Posting is PROVISIONAL (setting depreciation_posting_enabled, server lock) and starts at a chosen month,
 * so the depreciation already in the books from the Zoho history is not posted again. Nothing existing is changed.
 */
return new class extends Migration
{
    private const POSTING_COLUMNS = ['id', 'created_by', 'asset_id', 'month', 'amount', 'journal_entry_id', 'creator_id', 'created_at', 'updated_at'];

    public function up(): void
    {
        MigrationGuard::requireTable('assets_categories');
        $has = [MigrationGuard::expectColumn('assets_categories', 'expense_account_id', 'bigint unsigned YES -', 'chart_of_accounts.id'),
            MigrationGuard::expectColumn('assets_categories', 'accumulated_account_id', 'bigint unsigned YES -', 'chart_of_accounts.id')];
        if ($has === [true, false] || $has === [false, true]) {
            throw new RuntimeException('assets_categories has only one of the depreciation account columns; check it before migrating.');
        }
        if ($has === [false, false]) {
            Schema::table('assets_categories', function (Blueprint $table) {
                $table->foreignId('expense_account_id')->nullable()->after('name')->constrained('chart_of_accounts')->nullOnDelete();
                $table->foreignId('accumulated_account_id')->nullable()->after('expense_account_id')->constrained('chart_of_accounts')->nullOnDelete();
            });
        }

        if (Schema::hasTable('asset_depreciation_postings')) {
            $columns = Schema::getColumnListing('asset_depreciation_postings');
            $expected = self::POSTING_COLUMNS;
            // The G2 history migration (2026_12_27_000005) adds these later; a rerun after it accepts them too.
            $withHistory = [...self::POSTING_COLUMNS, 'depreciation_id', 'cost', 'category_id', 'cost_centre_id', 'expense_account_id',
                'accumulated_account_id', 'reversed_at', 'reversal_journal_id', 'reversed_by', 'reversal_reason', 'active_key'];
            sort($columns);
            sort($expected);
            sort($withHistory);
            if ($columns !== $expected && $columns !== $withHistory) {
                throw new RuntimeException('asset_depreciation_postings exists with unexpected columns; check it before migrating.');
            }
        } else {
            Schema::create('asset_depreciation_postings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('asset_id'); // no foreign key: the posting stays when an asset is deleted
                $table->char('month', 7); // YYYY-MM
                $table->decimal('amount', 15, 2);
                $table->foreignId('journal_entry_id')->constrained('journal_entries')->restrictOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->unique(['asset_id', 'month'], 'asset_depreciation_once');
                $table->index(['created_by', 'month']);
            });
        }

        $permission = Permission::firstOrCreate(['name' => 'post-asset-depreciation', 'guard_name' => 'web'],
            ['module' => 'assets', 'label' => 'Post Asset Depreciation', 'add_on' => 'Assets']);
        $companyRole = Role::where('name', 'company')->first();
        if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
            $companyRole->givePermissionTo($permission);
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('asset_depreciation_postings');
        MigrationGuard::refuseDropWithData('assets_categories', 'expense_account_id');
        MigrationGuard::refuseDropWithData('assets_categories', 'accumulated_account_id');
        Permission::where('name', 'post-asset-depreciation')->delete();
        Schema::dropIfExists('asset_depreciation_postings');
        if (Schema::hasColumn('assets_categories', 'expense_account_id')) {
            Schema::table('assets_categories', function (Blueprint $table) {
                $table->dropConstrainedForeignId('accumulated_account_id');
                $table->dropConstrainedForeignId('expense_account_id');
            });
        }
    }
};
