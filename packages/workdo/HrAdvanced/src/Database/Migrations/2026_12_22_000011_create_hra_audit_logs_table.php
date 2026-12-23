<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_audit_logs')) {
            Schema::create('hra_audit_logs', function (Blueprint $table) {
                $table->id();
                // Never cascade: the log must outlive the employee. The label keeps who it was after the row is gone.
                $table->foreignId('employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->string('employee_label')->nullable();
                $table->string('auditable_type', 100);
                $table->unsignedBigInteger('auditable_id');
                $table->string('field', 100);
                $table->text('old_value')->nullable();
                $table->text('new_value')->nullable();
                $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('ip', 45)->nullable();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamp('created_at')->useCurrent();

                $table->index(['auditable_type', 'auditable_id'], 'hra_audit_auditable_idx');
                $table->index(['created_by', 'created_at'], 'hra_audit_company_idx');
                $table->index(['employee_id', 'created_at'], 'hra_audit_employee_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_audit_logs');
    }
};
