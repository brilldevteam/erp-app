<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S9 (PROVISIONAL): loan register with a repayment schedule preview, and capital
 * work in progress (CWIP) projects with a capitalisation preview. Data and previews only: nothing is
 * posted, no balance changes, and existing fixed assets are not touched. CWIP projects are kept apart
 * from the Assets module, so no depreciation can run on them until a capitalisation rule is approved.
 * The HRM `loans` table (employee loans) is a different thing and is not used here.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-loan-register' => 'Manage Loan Register (preview)',
        'manage-cwip' => 'Manage Capital Work in Progress (preview)',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('finance_loans')) {
            Schema::create('finance_loans', function (Blueprint $table) {
                $table->id();
                $table->string('number', 30);
                $table->string('lender', 191);
                $table->string('reference', 100)->nullable();
                $table->decimal('principal', 15, 2);
                $table->decimal('annual_rate', 9, 4)->nullable();      // percent a year; empty = not known
                $table->date('start_date');                           // drawdown date
                $table->date('first_payment_date');
                $table->unsignedSmallInteger('instalments');
                $table->string('frequency', 20);                      // monthly or quarterly
                $table->string('method', 20);                         // annuity or equal_principal
                $table->unsignedBigInteger('liability_account_id')->nullable();
                $table->unsignedBigInteger('interest_account_id')->nullable();
                $table->unsignedBigInteger('bank_account_id')->nullable();
                $table->unsignedBigInteger('drawdown_journal_id')->nullable(); // source document of the drawdown
                $table->string('status', 20)->default('active');      // active or cancelled
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'number']);
            });
        }
        if (!Schema::hasTable('finance_loan_payments')) {
            Schema::create('finance_loan_payments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('loan_id')->index();
                $table->date('payment_date');
                $table->decimal('amount', 15, 2);
                $table->string('reference', 100)->nullable();
                $table->unsignedBigInteger('journal_id')->nullable(); // source document of the repayment
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('cwip_projects')) {
            Schema::create('cwip_projects', function (Blueprint $table) {
                $table->id();
                $table->string('number', 30);
                $table->string('name', 191);
                $table->unsignedBigInteger('cwip_account_id')->nullable();
                $table->unsignedBigInteger('asset_account_id')->nullable();
                $table->unsignedBigInteger('asset_category_id')->nullable();
                $table->date('expected_completion_date')->nullable();
                $table->string('status', 30)->default('under_construction'); // under_construction, ready, cancelled
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'number']);
            });
        }
        if (!Schema::hasTable('cwip_costs')) {
            Schema::create('cwip_costs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('source_type', 30);                    // purchase_invoice or journal_entry
                $table->unsignedBigInteger('source_id');
                $table->unsignedBigInteger('source_line_id');
                $table->decimal('source_amount', 15, 2);             // base amount when it was linked
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'source_type', 'source_line_id']);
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
        Schema::dropIfExists('cwip_costs');
        Schema::dropIfExists('cwip_projects');
        Schema::dropIfExists('finance_loan_payments');
        Schema::dropIfExists('finance_loans');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
