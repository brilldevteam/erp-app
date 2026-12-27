<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_approval_steps')) {
            Schema::create('hra_approval_steps', function (Blueprint $table) {
                $table->id();
                $table->foreignId('chain_id')->constrained('hra_approval_chains')->cascadeOnDelete();
                // Same position = parallel group. Positions are dense 1..n.
                $table->unsignedSmallInteger('position');
                $table->string('name_en', 150);
                $table->string('name_ar', 150)->nullable();
                // approve | checklist
                $table->string('kind', 12)->default('approve');
                $table->string('form_section', 40)->nullable();
                // role | direct_superior | department_head | fixed_user
                $table->string('approver_type', 20);
                $table->foreignId('role_id')->nullable()->constrained('roles')->nullOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                // {field, operator, setting|value}; null = always included
                $table->json('condition')->nullable();
                $table->foreignId('escalation_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->boolean('is_placeholder')->default(false);
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->index(['chain_id', 'position'], 'hra_approval_steps_chain_pos_idx');
                $table->index('created_by', 'hra_approval_steps_company_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_approval_steps');
    }
};
