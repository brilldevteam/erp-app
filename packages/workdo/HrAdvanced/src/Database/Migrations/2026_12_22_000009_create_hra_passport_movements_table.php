<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_passport_movements')) {
            Schema::create('hra_passport_movements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
                $table->foreignId('document_id')->nullable()->constrained('hra_documents')->nullOnDelete();
                // out | in
                $table->string('action', 10);
                // employee | hr_safe | pro | embassy | sponsor | other
                $table->string('holder', 20);
                $table->dateTime('moved_at');
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->string('reason')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['employee_id', 'moved_at', 'id'], 'hra_passport_emp_moved_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_passport_movements');
    }
};
