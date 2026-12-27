<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D2b (PROVISIONAL): bad-debt write-offs of sales invoices. A write-off reduces the invoice balance
 * and is kept apart from payments and credit notes; sales_invoices.written_off_amount holds the active total, so a
 * fully written-off invoice (status paid) can be shown as written off. The status enum is not changed.
 * Rerunnable: existing objects of the expected shape are kept; the down step refuses while write-offs exist.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'write-off-sales-invoices' => 'Write off sales invoices as bad debt',
        'cancel-invoice-write-offs' => 'Cancel bad-debt write-offs',
    ];

    public function up(): void
    {
        $writeOffColumns = ['id', 'company_id', 'sales_invoice_id', 'write_off_date', 'amount', 'base_amount', 'reason', 'journal_id', 'status',
            'cancel_journal_id', 'cancel_reason', 'cancelled_at', 'cancelled_by', 'request_token', 'creator_id', 'created_by', 'created_at', 'updated_at'];
        if (!MigrationGuard::expectTable('invoice_write_offs', $writeOffColumns)) {
            Schema::create('invoice_write_offs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id');
                $table->unsignedBigInteger('sales_invoice_id');
                $table->date('write_off_date');
                $table->decimal('amount', 15, 2);
                $table->decimal('base_amount', 15, 2);
                $table->string('reason', 500);
                $table->unsignedBigInteger('journal_id')->nullable();
                $table->string('status', 20)->default('posted');
                $table->unsignedBigInteger('cancel_journal_id')->nullable();
                $table->string('cancel_reason', 500)->nullable();
                $table->timestamp('cancelled_at')->nullable();
                $table->unsignedBigInteger('cancelled_by')->nullable();
                $table->string('request_token', 64)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['company_id', 'sales_invoice_id', 'status']);
                $table->unique(['company_id', 'request_token'], 'invoice_write_offs_request');
            });
        }
        MigrationGuard::requireTable('sales_invoices');
        if (!MigrationGuard::expectColumn('sales_invoices', 'written_off_amount', 'decimal(15,2) NO 0.00')) {
            Schema::table('sales_invoices', fn (Blueprint $table) => $table->decimal('written_off_amount', 15, 2)->default(0));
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
        MigrationGuard::refuseDropWithData('sales_invoices', 'written_off_amount', 0);
        if (Schema::hasTable('invoice_write_offs') && DB::table('invoice_write_offs')->exists()) {
            throw new RuntimeException('invoice_write_offs holds write-offs with journals. Cancel and archive them before rolling back.');
        }
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        if (Schema::hasColumn('sales_invoices', 'written_off_amount')) {
            Schema::table('sales_invoices', fn (Blueprint $table) => $table->dropColumn('written_off_amount'));
        }
        Schema::dropIfExists('invoice_write_offs');
    }
};
