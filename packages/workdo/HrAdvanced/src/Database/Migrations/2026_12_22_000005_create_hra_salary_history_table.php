<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_salary_history')) {
            Schema::create('hra_salary_history', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->date('effective_date');
                $table->decimal('basic_salary', 12, 2)->default(0);
                $table->decimal('accommodation_allowance', 12, 2)->default(0);
                $table->decimal('transport_allowance', 12, 2)->default(0);
                $table->decimal('other_allowance', 12, 2)->default(0);
                $table->decimal('mobile_allowance', 12, 2)->default(0);
                $table->decimal('previous_total', 12, 2)->nullable();
                $table->decimal('new_total', 12, 2)->nullable();
                $table->decimal('increment_amount', 12, 2)->nullable();
                $table->string('reason')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['employee_id', 'effective_date'], 'hra_salary_hist_emp_date_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_salary_history');
    }
};
