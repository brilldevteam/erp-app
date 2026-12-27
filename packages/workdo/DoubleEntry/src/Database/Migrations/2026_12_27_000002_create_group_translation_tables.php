<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 E2b (PROVISIONAL, Shakir #8 part 1): account mapping and currency translation for group reporting
 * (plan sections 15 and 15.10). New tables only; nothing in any company's books changes.
 * - group_account_maps: a member account mapped by hand to a group (home chart) account. No row = auto-match or unmapped.
 * - group_translation_rates: closing, average and spot rates, member currency to group currency, versioned and approved
 *   by a second user; one active approved rate per member, type and period (nullable `active` unique key).
 * - group_translation_openings (+ lines): the first-period translated equity and opening CTA, approved by a second user.
 * - group_translation_closes (+ lines): an approved, immutable translated trial balance of one member at a period end,
 *   with the sources it was built from so a later change marks it stale.
 * Rerunnable only when an existing table has exactly the expected columns. The down step refuses while any row exists.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['approve-group-translation' => 'Approve Group Translation Rates and Closes'];

    private const TABLES = [
        'group_account_maps' => ['id', 'created_by', 'member_company_id', 'member_account_id', 'group_account_id', 'set_by', 'created_at', 'updated_at'],
        'group_translation_rates' => ['id', 'created_by', 'member_company_id', 'rate_type', 'date_from', 'date_to', 'rate', 'member_currency', 'group_currency',
            'source', 'version', 'status', 'active', 'entered_by', 'approved_by', 'approved_at', 'supersedes_id', 'created_at', 'updated_at'],
        'group_translation_openings' => ['id', 'created_by', 'member_company_id', 'start_date', 'opening_cta', 'source', 'status', 'active',
            'entered_by', 'approved_by', 'approved_at', 'supersedes_id', 'created_at', 'updated_at'],
        'group_translation_opening_lines' => ['id', 'opening_id', 'member_account_id', 'own_amount', 'group_amount', 'created_at', 'updated_at'],
        'group_translation_closes' => ['id', 'created_by', 'member_company_id', 'period_from', 'period_to', 'status', 'active', 'sources',
            'profit_group', 'equity_group', 'opening_cta', 'closing_cta', 'cta_movement', 'rounding', 'entered_by', 'approved_by', 'approved_at',
            'supersedes_id', 'created_at', 'updated_at'],
        'group_translation_close_lines' => ['id', 'close_id', 'member_account_id', 'group_account_id', 'category', 'own_amount', 'rate_type',
            'rate_id', 'rate', 'group_amount', 'created_at', 'updated_at'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => $expected) {
            if (Schema::hasTable($table)) {
                $columns = Schema::getColumnListing($table);
                sort($columns);
                sort($expected);
                if ($columns !== $expected) {
                    throw new RuntimeException("$table exists with unexpected columns: ".implode(', ', $columns).'. Fix it by hand, then run the migration again.');
                }
                continue;
            }
            $this->{'create_'.$table}();
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'reports', 'label' => $label, 'add_on' => 'DoubleEntry']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    private function create_group_account_maps(): void
    {
        Schema::create('group_account_maps', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');           // the home (group) company
            $table->unsignedBigInteger('member_company_id');
            $table->unsignedBigInteger('member_account_id');    // chart_of_accounts.id of the member
            $table->unsignedBigInteger('group_account_id');     // chart_of_accounts.id of the home company
            $table->unsignedBigInteger('set_by')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'member_company_id', 'member_account_id'], 'gam_member_account_unique');
            $table->index(['created_by', 'member_company_id'], 'gam_pair_idx');
        });
    }

    private function create_group_translation_rates(): void
    {
        Schema::create('group_translation_rates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('member_company_id');
            $table->string('rate_type', 10);                    // closing, average, spot
            $table->date('date_from');
            $table->date('date_to');                            // same as date_from for closing and spot
            $table->decimal('rate', 20, 10);                    // member amount x rate = group amount
            $table->string('member_currency', 10);
            $table->string('group_currency', 10);
            $table->string('source', 255);
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 12)->default('draft');     // draft, approved, superseded
            $table->boolean('active')->nullable();              // true while it is the approved rate; null otherwise
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'member_company_id', 'rate_type', 'date_from', 'date_to', 'active'], 'gtr_active_unique');
            $table->index(['created_by', 'member_company_id', 'rate_type', 'status'], 'gtr_lookup_idx');
        });
    }

    private function create_group_translation_openings(): void
    {
        Schema::create('group_translation_openings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('member_company_id');
            $table->date('start_date');
            $table->decimal('opening_cta', 20, 2);
            $table->string('source', 500);
            $table->string('status', 12)->default('draft');
            $table->boolean('active')->nullable();
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'member_company_id', 'start_date', 'active'], 'gto_active_unique');
            $table->index(['created_by', 'member_company_id', 'status'], 'gto_lookup_idx');
        });
    }

    private function create_group_translation_opening_lines(): void
    {
        Schema::create('group_translation_opening_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('opening_id');
            $table->unsignedBigInteger('member_account_id');
            $table->decimal('own_amount', 20, 2);               // member currency, signed debit +
            $table->decimal('group_amount', 20, 2);             // historical group-currency amount, signed debit +
            $table->timestamps();
            $table->unique(['opening_id', 'member_account_id'], 'gtol_unique');
        });
    }

    private function create_group_translation_closes(): void
    {
        Schema::create('group_translation_closes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('member_company_id');
            $table->date('period_from');
            $table->date('period_to');
            $table->string('status', 12)->default('draft');
            $table->boolean('active')->nullable();
            $table->json('sources');                            // journal fingerprint, map fingerprint, rate ids, opening id/close id
            $table->decimal('profit_group', 20, 2);
            $table->decimal('equity_group', 20, 2);
            $table->decimal('opening_cta', 20, 2);
            $table->decimal('closing_cta', 20, 2);
            $table->decimal('cta_movement', 20, 2);
            $table->decimal('rounding', 20, 2);
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('supersedes_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'member_company_id', 'period_to', 'active'], 'gtc_active_unique');
            $table->index(['created_by', 'member_company_id', 'status'], 'gtc_lookup_idx');
        });
    }

    private function create_group_translation_close_lines(): void
    {
        Schema::create('group_translation_close_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('close_id');
            $table->unsignedBigInteger('member_account_id');
            $table->unsignedBigInteger('group_account_id')->nullable();
            $table->string('category', 20);
            $table->decimal('own_amount', 20, 2);
            $table->string('rate_type', 10)->nullable();
            $table->unsignedBigInteger('rate_id')->nullable();
            $table->decimal('rate', 20, 10)->nullable();
            $table->decimal('group_amount', 20, 2)->nullable();
            $table->timestamps();
            $table->index('close_id', 'gtcl_close_idx');
        });
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("$table has rows. Group translation data exists; do not roll back.");
            }
        }
        foreach (array_reverse(array_keys(self::TABLES)) as $table) {
            Schema::dropIfExists($table);
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
