<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_policies')) {
            Schema::create('hra_leave_policies', function (Blueprint $table) {
                $table->id();
                // annual | business | emergency | unpaid | local | sick | undertime | maternity | hajj | omrah
                $table->string('kind', 20);
                // Hrm leave type this kind is booked on (Hrm payroll and calendar read leave_applications.leave_type_id).
                $table->foreignId('leave_type_id')->nullable()->constrained('leave_types')->nullOnDelete();
                // Optional narrowing: a grade (hra_masters, type grade) and/or an establishment. Both null = company default.
                $table->foreignId('grade_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->foreignId('establishment_id')->nullable()->constrained('hra_establishments')->nullOnDelete();
                // yes | no | per_hr (HR marks paid and unpaid days on each request)
                $table->string('is_paid', 10)->default('per_hr');
                // NULL = not confirmed by HR yet (the UI warns "policy values not confirmed"); balance checks are skipped.
                $table->decimal('entitlement_days_per_year', 8, 2)->nullable();
                // none | monthly | yearly
                $table->string('accrual', 10)->default('none');
                $table->decimal('paid_days', 8, 2)->nullable();
                $table->decimal('max_days_per_request', 8, 2)->nullable();
                $table->unsignedSmallInteger('max_requests_per_year')->nullable();
                // calendar | working
                $table->string('day_basis', 10)->default('calendar');
                $table->boolean('half_day_allowed')->default(false);
                $table->boolean('requires_attachment')->default(false);
                $table->boolean('requires_reason')->default(false);
                $table->boolean('once_in_service')->default(false);
                $table->boolean('female_only')->default(false);
                // Emergency: days above max_days_per_request come off the annual balance.
                $table->boolean('excess_from_annual')->default(false);
                // true = holidays inside the delay window count as delay days; false = they are excluded.
                $table->boolean('counts_holidays_in_delay')->default(true);
                // none | company | allowance | employee_choice
                $table->string('ticket_mode', 20)->default('none');
                $table->text('notes')->nullable();
                $table->boolean('is_active')->default(true);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                // One policy per company + kind + grade + establishment (nulls are distinct in MySQL: the service also checks).
                $table->unique(['created_by', 'kind', 'grade_id', 'establishment_id'], 'hra_leave_policy_scope_unique');
                $table->index(['created_by', 'kind'], 'hra_leave_policy_kind_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_policies');
    }
};
