<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Finance phase 2 D1b (PROVISIONAL): a vendor may be allowed to bill stock goods before they are received.
 * Off for every vendor (nullable, read as false). Changing it needs edit-vendor plus allow-bill-before-receipt.
 * Rerunnable: an existing column of the same type is kept; another type stops the migration.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['allow-bill-before-receipt' => 'Allow vendor bills before goods receipt'];

    public function up(): void
    {
        MigrationGuard::requireTable('vendors');
        if (!MigrationGuard::expectColumn('vendors', 'allow_bill_before_receipt', 'tinyint(1) YES 0')) {
            Schema::table('vendors', function (Blueprint $table) {
                $table->boolean('allow_bill_before_receipt')->nullable()->default(false);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['module' => 'purchases', 'label' => $label, 'add_on' => 'PurchaseOrder']);
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('vendors', 'allow_bill_before_receipt', 0);
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        if (Schema::hasColumn('vendors', 'allow_bill_before_receipt')) {
            Schema::table('vendors', fn (Blueprint $table) => $table->dropColumn('allow_bill_before_receipt'));
        }
    }
};
