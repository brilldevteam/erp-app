<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D3a (PROVISIONAL): posted month-end FX revaluation runs. One active run per company and
 * revaluation date, enforced by the database (active is 1 for a posted run and NULL once cancelled, so cancelled
 * runs never clash). Each run stores the rates, documents and journal lines it posted.
 * Rerunnable: an existing table with the expected columns is kept; anything else stops the migration.
 * The down step refuses while the table holds runs, so financial history is never dropped.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'post-fx-revaluation' => 'Post the month-end FX revaluation',
        'cancel-fx-revaluation' => 'Cancel a posted FX revaluation',
    ];

    private const COLUMNS = ['id', 'company_id', 'revaluation_date', 'reversal_date', 'journal_id', 'reversal_journal_id', 'cancel_journal_id', 'cancel_reversal_journal_id',
        'gain', 'loss', 'rates', 'lines', 'status', 'active', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('fx_revaluation_runs')) {
            $columns = Schema::getColumnListing('fx_revaluation_runs');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('fx_revaluation_runs already exists with different columns. Fix it by hand, then run the migration again.');
            }
        } else {
            Schema::create('fx_revaluation_runs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->date('revaluation_date');
                $table->date('reversal_date');
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->unsignedBigInteger('reversal_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_reversal_journal_id')->nullable();
                $table->decimal('gain', 15, 2)->default(0);
                $table->decimal('loss', 15, 2)->default(0);
                $table->json('rates')->nullable();
                $table->json('lines')->nullable();
                $table->string('status', 20)->default('posted');
                $table->boolean('active')->nullable()->default(true);
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->unique(['company_id', 'revaluation_date', 'active'], 'fx_revaluation_runs_one_active');
                $table->index(['company_id', 'status']);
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
        if (Schema::hasTable('fx_revaluation_runs') && DB::table('fx_revaluation_runs')->exists()) {
            throw new RuntimeException('fx_revaluation_runs holds revaluation runs with journals. Cancel and archive them before rolling back.');
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('fx_revaluation_runs');
    }
};
