<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Shakir Step 5 stage S11 (PROVISIONAL): month-end close checklist. Tasks with owners, and for each month a
 * record of who finished each task with a note as evidence. A checklist never closes or reopens a month and
 * never stops a closing: the Accounting Periods page only shows the tasks still open.
 */
return new class extends Migration
{
    private const PERMISSIONS = [
        'view-close-checklist' => 'View Month-End Close Checklist (preview)',
        'manage-close-checklist' => 'Manage Month-End Close Checklist tasks (preview)',
        'complete-close-checklist' => 'Complete Month-End Close Checklist tasks (preview)',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('close_checklist_tasks')) {
            Schema::create('close_checklist_tasks', function (Blueprint $table) {
                $table->id();
                $table->string('name', 191);
                $table->text('description')->nullable();
                $table->unsignedBigInteger('owner_id')->nullable();     // a user of the same company; empty = not set
                $table->unsignedSmallInteger('due_days')->nullable();   // days after the month end; empty = no due date
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(true);            // tasks are switched off, never deleted, so history stays
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['created_by', 'is_active']);
            });
        }
        if (!Schema::hasTable('close_checklist_items')) {
            Schema::create('close_checklist_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('task_id');
                $table->char('month', 7);                               // Y-m
                $table->string('task_name', 191);                       // the task name when it was finished
                $table->string('status', 20);                           // done or not_applicable
                $table->text('evidence');
                $table->string('evidence_link', 500)->nullable();
                $table->boolean('month_closed_at_completion')->default(false);
                $table->unsignedBigInteger('completed_by');
                $table->timestamp('completed_at');
                $table->timestamp('undone_at')->nullable();             // an undone record stays for the history
                $table->unsignedBigInteger('undone_by')->nullable();
                $table->string('undo_reason', 500)->nullable();
                $table->unsignedBigInteger('creator_id')->nullable();
                $table->unsignedBigInteger('created_by');
                $table->timestamps();
                $table->index(['created_by', 'month']);
                $table->index(['task_id', 'month']);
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
        Schema::dropIfExists('close_checklist_items');
        Schema::dropIfExists('close_checklist_tasks');
        Permission::whereIn('name', array_keys(self::PERMISSIONS))->delete();
    }
};
