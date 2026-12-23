<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_department_heads')) {
            Schema::create('hra_department_heads', function (Blueprint $table) {
                $table->id();
                // Who heads a Hrm department (Hrm departments have no head column). One head per department.
                $table->foreignId('department_id')->constrained('departments')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['created_by', 'department_id'], 'hra_dept_heads_unique');
                $table->index('user_id', 'hra_dept_heads_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_department_heads');
    }
};
