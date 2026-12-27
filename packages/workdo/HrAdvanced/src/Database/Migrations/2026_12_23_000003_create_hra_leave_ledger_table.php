<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_ledger')) {
            // Append-only: rows are never updated or deleted by the application. A correction is a new row (reversal / adjustment).
            Schema::create('hra_leave_ledger', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                // Balance bucket = leave kind (annual, sick, ...).
                $table->string('bucket', 20);
                $table->unsignedSmallInteger('year');
                // opening | accrual | taken | adjustment | reversal
                $table->string('entry_type', 12);
                // What produced the row: approval | excess | delay | import | cancel | manual | accrual | opening
                $table->string('source', 12);
                // Signed: credits positive, days taken negative. Closing balance = sum.
                $table->decimal('days', 8, 2);
                $table->date('effective_date');
                // nullOnDelete keeps the history if Hrm deletes the application.
                $table->foreignId('leave_application_id')->nullable()->constrained('leave_applications')->nullOnDelete();
                // Makes opening rows and accrual runs idempotent (e.g. "open:2026", "accrual:2026-03").
                $table->string('period_key', 20)->nullable();
                $table->text('reason')->nullable();
                $table->boolean('is_imported')->default(false);
                $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['created_by', 'employee_id', 'bucket', 'year'], 'hra_leave_ledger_balance_idx');
                $table->index('leave_application_id', 'hra_leave_ledger_app_idx');
                // The same leave can post each (type, bucket, source) once: approving twice cannot double-post.
                $table->unique(['leave_application_id', 'entry_type', 'bucket', 'source'], 'hra_leave_ledger_once_unique');
                $table->unique(['employee_id', 'bucket', 'entry_type', 'period_key'], 'hra_leave_ledger_period_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_ledger');
    }
};
