<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_payroll_items')) {
            // Hand-off to payroll. Nothing here touches Hrm payroll tables; payroll reads pending rows once a hook is approved.
            Schema::create('hra_payroll_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('leave_application_id')->nullable()->constrained('leave_applications')->nullOnDelete();
                // unpaid_days | delay_days | undertime_hours
                $table->string('kind', 20);
                $table->decimal('quantity', 8, 2);
                // The date the deduction belongs to (decides the payroll period).
                $table->date('period_date');
                // pending | posted | cancelled
                $table->string('status', 10)->default('pending');
                // 1 while status != cancelled, NULL once cancelled: the unique key below then allows one live row per leave + kind.
                $table->boolean('is_active')->nullable()->default(true);
                // Hrm payrolls.id is not enforced as a key here: payroll lives in another module and may be rebuilt.
                $table->unsignedBigInteger('payroll_id')->nullable();
                $table->timestamp('posted_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['leave_application_id', 'kind', 'is_active'], 'hra_payroll_items_once_unique');
                $table->index(['created_by', 'status', 'period_date'], 'hra_payroll_items_pending_idx');
                $table->index('employee_id', 'hra_payroll_items_employee_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_payroll_items');
    }
};
