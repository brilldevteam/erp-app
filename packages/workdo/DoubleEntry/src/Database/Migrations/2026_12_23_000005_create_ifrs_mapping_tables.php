<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S1 (PROVISIONAL): statement lines a company defines, and a manual link from each
 * account to one line. Used only for a preview; journals and the existing reports are not affected.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-ifrs-mapping' => 'Manage IFRS Mapping',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('ifrs_lines')) {
            Schema::create('ifrs_lines', function (Blueprint $table) {
                $table->id();
                $table->string('statement', 10);                 // sfp (financial position) or pl (profit or loss)
                $table->string('section', 100);                  // e.g. Non-current assets, Revenue
                $table->string('code', 30);
                $table->string('name', 191);
                $table->string('presentation', 10);              // debit or credit: which balance shows as positive
                $table->unsignedInteger('sort_order')->default(0);
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'code']);
            });
        }
        if (!Schema::hasTable('ifrs_account_mappings')) {
            Schema::create('ifrs_account_mappings', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('account_id');
                $table->foreignId('ifrs_line_id')->constrained('ifrs_lines')->restrictOnDelete();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
                $table->unique(['created_by', 'account_id']);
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
        Schema::dropIfExists('ifrs_account_mappings');
        Schema::dropIfExists('ifrs_lines');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
