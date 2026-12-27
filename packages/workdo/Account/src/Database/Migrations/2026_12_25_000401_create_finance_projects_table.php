<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir #51 (C1a stage 7): the company's own list of finance projects. Income and expense lines can be tagged
 * with one, so profit can be shown per project. Finance never depends on the Taskly add-on; a project may
 * optionally point at one Taskly project of the same company.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'manage-finance-projects' => 'Manage Finance Projects',
        'create-finance-projects' => 'Create Finance Projects',
        'edit-finance-projects' => 'Edit Finance Projects',
        'delete-finance-projects' => 'Delete Finance Projects',
    ];

    private const COLUMNS = ['id', 'code', 'name', 'description', 'status', 'taskly_project_id', 'creator_id', 'created_by', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('finance_projects')) {
            $missing = array_diff(self::COLUMNS, Schema::getColumnListing('finance_projects'));
            if ($missing) {
                throw new RuntimeException('Table finance_projects exists without the expected columns: '.implode(', ', $missing));
            }
        } else {
            Schema::create('finance_projects', function (Blueprint $table) {
                $table->id();
                $table->string('code', 20);
                $table->string('name', 120);
                $table->text('description')->nullable();
                $table->string('status', 10)->default('active');
                $table->unsignedBigInteger('taskly_project_id')->nullable();
                $table->foreignId('creator_id')->nullable()->index();
                $table->foreignId('created_by');
                $table->timestamps();

                $table->unique(['created_by', 'code']);
                $table->unique(['created_by', 'taskly_project_id']);
                $table->index(['created_by', 'status']);
            });
        }

        $companyRole = Role::where('name', 'company')->first();
        foreach (self::PERMISSIONS as $name => $label) {
            $permission = Permission::firstOrCreate(
                ['name' => $name, 'guard_name' => 'web'],
                ['module' => 'finance-projects', 'label' => $label, 'add_on' => 'Account']
            );
            if ($companyRole && !$companyRole->hasPermissionTo($permission)) {
                $companyRole->givePermissionTo($permission);
            }
        }
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('finance_projects');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
        Schema::dropIfExists('finance_projects');
    }
};
