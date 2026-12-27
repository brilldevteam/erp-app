<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_performance_reviews')) {
            Schema::create('hra_performance_reviews', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->date('review_date');
                // Empty string (not null) when unused, so the unique key below also protects reviews without a period.
                $table->string('period_label', 50)->default('');
                $table->decimal('score', 5, 2)->nullable();
                $table->string('rating', 50)->nullable();
                $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('comments')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['employee_id', 'review_date', 'period_label'], 'hra_reviews_emp_date_period_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_performance_reviews');
    }
};
