<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S3 (PROVISIONAL): closing rates an accountant enters for a revaluation date. They feed
 * only the FX revaluation preview: nothing is posted and no balance or journal changes.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-fx-revaluation' => 'Manage FX Revaluation',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('fx_revaluation_rates')) {
            Schema::create('fx_revaluation_rates', function (Blueprint $table) {
                $table->id();
                $table->date('rate_date');
                $table->string('currency_code', 10);
                $table->decimal('rate', 18, 8);                     // 1 unit of the currency in the base currency
                $table->string('notes', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'rate_date', 'currency_code']);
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
        Schema::dropIfExists('fx_revaluation_rates');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
