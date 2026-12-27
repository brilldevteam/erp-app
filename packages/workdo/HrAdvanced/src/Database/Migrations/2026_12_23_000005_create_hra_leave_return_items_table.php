<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_leave_return_items')) {
            // Re-joining checklist: what the employee hands back.
            Schema::create('hra_leave_return_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('leave_application_id')->constrained('leave_applications')->cascadeOnDelete();
                // equipment | keys | laptop | sim | passport | vehicle | accommodation_keys | other
                $table->string('item', 30);
                // returned | not_applicable | outstanding
                $table->string('status', 20)->default('outstanding');
                $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('confirmed_at')->nullable();
                $table->text('notes')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['leave_application_id', 'item'], 'hra_return_items_once_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_leave_return_items');
    }
};
