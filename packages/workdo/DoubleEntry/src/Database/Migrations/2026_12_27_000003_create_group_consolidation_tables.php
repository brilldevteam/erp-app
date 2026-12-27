<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 E2c (PROVISIONAL, Shakir #8 part 2): group adjustments, eliminations, ownership and the group period
 * lock (plan sections 16 and 16.11). New tables only; nothing in any company's books changes.
 * - group_adjustments (+ lines): balanced entries in the home (group) chart, kept apart from every company's journals.
 *   Draft, posted by a second user, cancelled only by a posted compensating entry. Elimination proposals use the
 *   nullable `active` unique key so there is one active proposal per period, member, kind and pair.
 * - group_ownership: dated ownership confirmations (only 100% is supported), with evidence.
 * - group_period_locks: history of group period closes and reopenings; the latest row is the current lock.
 * Rerunnable only when an existing table has exactly the expected columns. The down step refuses while any row exists.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-group-adjustments' => 'Enter Group Adjustments and Propose Eliminations',
        'approve-group-adjustments' => 'Post and Cancel Group Adjustments',
        'manage-group-ownership' => 'Confirm Group Ownership',
        'close-group-period' => 'Close and Reopen Group Periods',
    ];

    private const TABLES = [
        'group_adjustments' => ['id', 'created_by', 'period_from', 'period_to', 'kind', 'reference', 'reason', 'status', 'active', 'member_company_id',
            'pair_key', 'source_fingerprint', 'source', 'carry_forward', 'entered_by', 'approved_by', 'approved_at', 'cancelled_by', 'cancelled_at',
            'cancel_reason', 'cancels_id', 'created_at', 'updated_at'],
        'group_adjustment_lines' => ['id', 'adjustment_id', 'group_account_id', 'member_company_id', 'debit', 'credit', 'description',
            'source_type', 'source_id', 'created_at', 'updated_at'],
        'group_ownership' => ['id', 'created_by', 'member_company_id', 'percent', 'effective_from', 'evidence', 'status', 'active',
            'confirmed_by', 'confirmed_at', 'superseded_id', 'created_at', 'updated_at'],
        'group_period_locks' => ['id', 'created_by', 'closed_through', 'previous_through', 'action', 'reason', 'set_by', 'created_at', 'updated_at'],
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

    private function create_group_adjustments(): void
    {
        Schema::create('group_adjustments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');                    // the home (group) company
            $table->date('period_from');
            $table->date('period_to');                                   // the adjustment date
            $table->string('kind', 24);                                  // manual, elimination_balance, elimination_trade, cancellation
            $table->string('reference', 100)->nullable();
            $table->string('reason', 500);
            $table->string('status', 12)->default('draft');              // draft, posted, cancelled, discarded, stale
            $table->boolean('active')->nullable();                       // proposals: true while draft or posted
            $table->unsignedBigInteger('member_company_id')->nullable(); // proposals: the member of the pair
            $table->string('pair_key', 100)->nullable();                 // proposals: the pair, independent of revision
            $table->string('source_fingerprint', 64)->nullable();
            $table->json('source')->nullable();                          // proposal detail: pairs, amounts, differences, exclusions
            $table->boolean('carry_forward')->default(false);
            $table->unsignedBigInteger('entered_by')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedBigInteger('cancelled_by')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 500)->nullable();
            $table->unsignedBigInteger('cancels_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'period_to', 'member_company_id', 'kind', 'pair_key', 'active'], 'gadj_proposal_unique');
            $table->index(['created_by', 'period_to', 'status'], 'gadj_period_idx');
        });
    }

    private function create_group_adjustment_lines(): void
    {
        Schema::create('group_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('adjustment_id');
            $table->unsignedBigInteger('group_account_id');              // chart_of_accounts.id of the home company
            $table->unsignedBigInteger('member_company_id')->nullable();
            $table->decimal('debit', 20, 2)->default(0);
            $table->decimal('credit', 20, 2)->default(0);
            $table->string('description', 255)->nullable();
            $table->string('source_type', 30)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->timestamps();
            $table->index('adjustment_id', 'gadjl_adjustment_idx');
        });
    }

    private function create_group_ownership(): void
    {
        Schema::create('group_ownership', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->unsignedBigInteger('member_company_id');
            $table->decimal('percent', 7, 4);
            $table->date('effective_from');
            $table->string('evidence', 500);
            $table->string('status', 12)->default('active');             // active, superseded
            $table->boolean('active')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('superseded_id')->nullable();
            $table->timestamps();
            $table->unique(['created_by', 'member_company_id', 'effective_from', 'active'], 'gown_active_unique');
        });
    }

    private function create_group_period_locks(): void
    {
        Schema::create('group_period_locks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by');
            $table->date('closed_through')->nullable();                  // the lock after this action (null = no lock)
            $table->date('previous_through')->nullable();
            $table->string('action', 10);                                // close, reopen
            $table->string('reason', 500);
            $table->unsignedBigInteger('set_by')->nullable();
            $table->timestamps();
            $table->index(['created_by', 'id'], 'gpl_company_idx');
        });
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            if (Schema::hasTable($table) && DB::table($table)->exists()) {
                throw new RuntimeException("$table has rows. Group consolidation data exists; do not roll back.");
            }
        }
        foreach (array_reverse(array_keys(self::TABLES)) as $table) {
            Schema::dropIfExists($table);
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
