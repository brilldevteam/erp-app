<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_employee_profiles')) {
            Schema::create('hra_employee_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->string('name_ar')->nullable();
                $table->string('file_no', 50)->nullable();
                $table->string('salary_no', 50)->nullable();
                // working | on_leave | absconded | under_cancellation | cancelled | transferred
                $table->string('status', 30)->default('working');
                $table->string('exit_permission', 100)->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('superior_employee_id')->nullable()->constrained('employees')->nullOnDelete();
                // Master links are set null if a master is removed; controllers block deleting a master that is in use.
                $table->foreignId('grade_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->foreignId('establishment_id')->nullable()->constrained('hra_establishments')->nullOnDelete();
                $table->foreignId('work_location_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->foreignId('job_title_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->foreignId('id_profession_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->foreignId('nationality_id')->nullable()->constrained('hra_masters')->nullOnDelete();
                $table->decimal('accommodation_allowance', 12, 2)->default(0);
                $table->decimal('transport_allowance', 12, 2)->default(0);
                $table->decimal('other_allowance', 12, 2)->default(0);
                $table->decimal('mobile_allowance', 12, 2)->default(0);
                $table->decimal('contract_salary', 12, 2)->nullable();
                $table->boolean('salary_as_per_contract')->default(true);
                $table->date('last_contract_date')->nullable();
                $table->decimal('old_salary', 12, 2)->nullable();
                $table->date('last_increment_date')->nullable();
                $table->decimal('increment_amount', 12, 2)->nullable();
                $table->string('education')->nullable();
                $table->boolean('nda_signed')->default(false);
                $table->date('nda_date')->nullable();
                $table->date('last_vacation_date')->nullable();
                $table->date('last_rejoin_date')->nullable();
                $table->unsignedSmallInteger('annual_leave_days')->nullable();
                $table->string('air_ticket_destination')->nullable();
                $table->boolean('air_ticket_as_per_contract')->default(true);
                $table->string('iban', 50)->nullable();
                $table->string('photo_path')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique('employee_id', 'hra_profiles_employee_unique');
                $table->index(['created_by', 'status'], 'hra_profiles_company_status_idx');
            });
            // Fixed value sets are also enforced by the database (MySQL 8.0.16+). Form Requests validate them first.
            if (in_array(\Illuminate\Support\Facades\DB::getDriverName(), ['mysql'], true)) {
                \Illuminate\Support\Facades\DB::statement("ALTER TABLE hra_employee_profiles ADD CONSTRAINT hra_profiles_status_chk CHECK (status IN ('working','on_leave','absconded','under_cancellation','cancelled','transferred'))");
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_employee_profiles');
    }
};
