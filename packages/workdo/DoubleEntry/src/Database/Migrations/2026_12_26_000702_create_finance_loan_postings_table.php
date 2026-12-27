<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D3b (PROVISIONAL): posted loan journals (drawdown, instalment, month-end current-portion reclass).
 * One active posting per company, loan and slot, enforced by the database. The slot is "drawdown", "i:<instalment
 * number>" or "r:<month end>", so changing a date never allows a second posting of the same instalment. Cancelled
 * postings have active NULL and never clash.
 * Also adds the short-term loan account used by the reclass to finance_loans.
 * Rerunnable: an existing table or column of the expected shape is kept; anything else stops the migration.
 * The down step refuses while postings exist, so financial history is never dropped.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'post-loan-journals' => 'Post loan drawdown, instalment and current-portion journals',
        'cancel-loan-journals' => 'Cancel posted loan journals',
    ];

    private const COLUMNS = ['id', 'company_id', 'loan_id', 'kind', 'slot', 'instalment_no', 'posting_date', 'reversal_date', 'principal', 'interest', 'amount',
        'payment_id', 'linked', 'journal_id', 'reversal_journal_id', 'cancel_journal_id', 'cancel_reversal_journal_id', 'lines', 'status', 'active',
        'cancel_reason', 'cancelled_at', 'cancelled_by', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('finance_loan_postings')) {
            $columns = Schema::getColumnListing('finance_loan_postings');
            sort($columns);
            $expected = self::COLUMNS;
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('finance_loan_postings already exists with different columns. Fix it by hand, then run the migration again.');
            }
        } else {
            Schema::create('finance_loan_postings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('loan_id');
                $table->string('kind', 20);
                $table->string('slot', 30);
                $table->unsignedInteger('instalment_no')->nullable();
                $table->date('posting_date');
                $table->date('reversal_date')->nullable();
                $table->decimal('principal', 15, 2)->default(0);
                $table->decimal('interest', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0);
                $table->unsignedBigInteger('payment_id')->nullable();
                $table->boolean('linked')->default(false);
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->unsignedBigInteger('reversal_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_journal_id')->nullable();
                $table->unsignedBigInteger('cancel_reversal_journal_id')->nullable();
                $table->json('lines')->nullable();
                $table->string('status', 20)->default('posted');
                $table->boolean('active')->nullable()->default(true);
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->unique(['company_id', 'loan_id', 'slot', 'active'], 'finance_loan_postings_one_active');
                $table->index(['company_id', 'loan_id', 'status']);
                $table->index('payment_id');
            });
        }

        MigrationGuard::requireTable('finance_loans');
        if (!MigrationGuard::expectColumn('finance_loans', 'short_term_account_id', 'bigint unsigned YES -')) {
            Schema::table('finance_loans', fn (Blueprint $table) => $table->unsignedBigInteger('short_term_account_id')->nullable()->after('liability_account_id'));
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
        MigrationGuard::refuseDropWithData('finance_loans', 'short_term_account_id');
        if (Schema::hasTable('finance_loan_postings') && DB::table('finance_loan_postings')->exists()) {
            throw new RuntimeException('finance_loan_postings holds posted loan journals. Cancel and archive them before rolling back.');
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('finance_loan_postings');
        if (Schema::hasColumn('finance_loans', 'short_term_account_id')) {
            Schema::table('finance_loans', fn (Blueprint $table) => $table->dropColumn('short_term_account_id'));
        }
    }
};
