<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_details')) {
            Schema::create('hra_leave_details', function (Blueprint $table) {
                $table->id();
                // The base record is Hrm's leave_applications row (its employee_id is a users.id); this sidecar keys by employees.id.
                $table->foreignId('leave_application_id')->constrained('leave_applications')->cascadeOnDelete();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('kind', 20);
                // requested | approved | rejected | cancelled | ended (Hrm's own status only knows pending/approved/rejected)
                $table->string('state', 12)->default('requested');
                $table->foreignId('policy_id')->nullable()->constrained('hra_leave_policies')->nullOnDelete();
                // Exact days (Hrm total_days is an integer column, so half days are stored here).
                $table->decimal('days', 8, 2)->default(0);
                // Days that come off the annual balance because the kind's cap was exceeded (emergency).
                $table->decimal('excess_annual_days', 8, 2)->default(0);

                $table->foreignId('handover_to_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                $table->timestamp('handover_confirmed_at')->nullable();
                $table->foreignId('handover_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->date('last_working_day')->nullable();
                $table->string('destination_country', 100)->nullable();
                $table->foreignId('destination_airport_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->text('address_abroad')->nullable();
                $table->string('phone_abroad', 50)->nullable();
                $table->text('address_local')->nullable();
                $table->string('phone_local', 50)->nullable();
                // none | company | allowance | not_required
                $table->string('ticket_option', 20)->default('none');
                $table->decimal('ticket_allowance_amount', 10, 2)->nullable();
                $table->timestamp('conditions_accepted_at')->nullable();
                $table->string('medical_certificate_path')->nullable();
                $table->string('medical_certificate_name')->nullable();
                $table->decimal('undertime_hours', 5, 2)->nullable();
                $table->boolean('with_permission')->nullable();

                // HR section: filled by HR on approval.
                $table->decimal('hr_paid_days', 8, 2)->nullable();
                $table->decimal('hr_unpaid_days', 8, 2)->nullable();
                $table->decimal('hr_unpaid_hours', 5, 2)->nullable();
                $table->decimal('hr_eligible_paid_days', 8, 2)->nullable();
                $table->text('hr_override_reason')->nullable();
                $table->foreignId('hr_override_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('hr_override_at')->nullable();
                // QID / passport (masked) and their expiry at the time of the request.
                $table->json('expiry_snapshot')->nullable();

                // Re-joining.
                $table->date('actual_return_date')->nullable();
                $table->decimal('delay_days', 8, 2)->nullable();
                // unpaid | annual_balance | none
                $table->string('delay_treatment', 20)->nullable();
                $table->foreignId('returned_recorded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('returned_at')->nullable();
                $table->text('rejoin_notes')->nullable();
                $table->text('rejoin_override_reason')->nullable();

                $table->timestamp('cancelled_at')->nullable();
                $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('cancel_reason')->nullable();
                $table->boolean('is_imported')->default(false);

                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique('leave_application_id', 'hra_leave_details_app_unique');
                $table->index(['created_by', 'state'], 'hra_leave_details_state_idx');
                $table->index(['employee_id', 'kind'], 'hra_leave_details_emp_kind_idx');
                $table->index('handover_to_employee_id', 'hra_leave_details_handover_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_details');
    }
};
