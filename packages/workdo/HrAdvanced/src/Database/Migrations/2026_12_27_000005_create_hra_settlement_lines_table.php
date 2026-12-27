<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('hra_settlement_lines') || !Schema::hasTable('hra_settlements')) {
            return;
        }
        Schema::create('hra_settlement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('settlement_id')->constrained('hra_settlements')->cascadeOnDelete();
            // salary | leave | eos | ticket | addition | loan | charge | deduction
            $table->string('kind', 12);
            $table->string('label', 190);
            // Always positive: direction says whether it is paid to or taken from the employee.
            $table->decimal('amount', 12, 2);
            // payment | deduction
            $table->string('direction', 10);
            // false for the salary line (payroll pays it itself)
            $table->boolean('post_to_payroll')->default(true);
            $table->boolean('is_manual')->default(false);
            // loan (source_id = hra_loans.id) | clearance_item (source_id = null, label names it)
            $table->string('source_type', 30)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->index(['settlement_id', 'sort'], 'hra_settlement_lines_order_idx');
            $table->index(['source_type', 'source_id'], 'hra_settlement_lines_source_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_settlement_lines');
    }
};
