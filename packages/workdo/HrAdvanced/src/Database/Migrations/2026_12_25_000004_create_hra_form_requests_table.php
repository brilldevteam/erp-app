<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_form_requests')) {
            Schema::create('hra_form_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('template_id')->constrained('hra_form_templates')->restrictOnDelete();
                // The revision the form was created under. Signed forms keep it for ever: never cascades.
                $table->foreignId('template_version_id')->constrained('hra_form_template_versions')->restrictOnDelete();
                $table->string('number', 30);
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // draft | submitted | in_approval | returned | approved | rejected | cancelled
                $table->string('status', 12)->default('draft');
                // {section key: {field key: value, items: {item key: {status, remarks, value}}}}
                $table->json('data')->nullable();
                // {submitted: {...}, final: {...}} employee master values frozen at submit and at the final approval.
                $table->json('lookup_snapshot')->nullable();
                // The Hrm leave application this form created or refers to.
                $table->foreignId('leave_application_id')->nullable()->constrained('leave_applications')->nullOnDelete();
                // hra_approval_requests.id (no FK: the approval engine is a separate, liftable module).
                $table->unsignedBigInteger('approval_request_id')->nullable();
                $table->foreignId('requested_by_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->dateTime('submitted_at')->nullable();
                $table->dateTime('final_at')->nullable();
                // Archived copy of the finished form (private disk).
                $table->string('final_pdf_path', 255)->nullable();
                $table->text('cancelled_reason')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'number'], 'hra_form_requests_number_unique');
                $table->index(['created_by', 'status'], 'hra_form_requests_status_idx');
                $table->index('employee_id', 'hra_form_requests_employee_idx');
                $table->index(['created_by', 'template_id', 'created_at'], 'hra_form_requests_template_idx');
                $table->index('leave_application_id', 'hra_form_requests_leave_idx');
                $table->index('approval_request_id', 'hra_form_requests_approval_idx');
                $table->index('requested_by_user_id', 'hra_form_requests_requester_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_form_requests');
    }
};
