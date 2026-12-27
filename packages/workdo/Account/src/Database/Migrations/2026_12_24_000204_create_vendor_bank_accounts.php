<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2, stage C2 (Shakir #20): vendor bank details with a trust step (Odoo "trusted" bank accounts).
 * A new or changed account is untrusted; another user with trust-vendor-bank-accounts trusts it; a trusted account's
 * number can no longer be changed. Numbers are stored like company bank accounts and shown masked in reports and audit.
 * Rerunnable only when an existing table has exactly the expected columns.
 */
return new class extends Migration
{
    private const COLUMNS = ['id', 'created_by', 'vendor_id', 'bank_name', 'account_name', 'account_number', 'iban', 'swift_code', 'currency_code',
        'is_active', 'entered_by', 'trusted_by', 'trusted_at', 'created_at', 'updated_at'];

    private const PERMISSIONS = [
        'manage-vendor-bank-accounts' => 'Manage Vendor Bank Accounts',
        'trust-vendor-bank-accounts' => 'Trust Vendor Bank Accounts',
    ];

    public function up(): void
    {
        if (Schema::hasTable('vendor_bank_accounts')) {
            $columns = Schema::getColumnListing('vendor_bank_accounts');
            $expected = self::COLUMNS;
            sort($columns);
            sort($expected);
            if ($columns !== $expected) {
                throw new RuntimeException('vendor_bank_accounts exists with unexpected columns; check it before migrating.');
            }
        } else {
            Schema::create('vendor_bank_accounts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();
                $table->string('bank_name', 120);
                $table->string('account_name', 120);
                $table->string('account_number', 64);
                $table->string('iban', 64)->nullable();
                $table->string('swift_code', 20)->nullable();
                $table->char('currency_code', 3)->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('trusted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('trusted_at')->nullable();
                $table->timestamps();
                $table->index(['created_by', 'vendor_id']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'vendors', 'label' => $label, 'add_on' => 'Account']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('vendor_bank_accounts');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('vendor_bank_accounts');
    }
};
