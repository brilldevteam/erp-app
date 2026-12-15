<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Construction: bill of quantities per project, progress claims (interim certificates) and retention releases.
 * New tables only. Money columns are decimal(15,2); quantities decimal(15,3); percentages decimal(5,2).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_boq_terms')) {
            Schema::create('project_boq_terms', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->unique();
                $table->decimal('retention_percent', 5, 2)->default(10);
                $table->foreignId('creator_id')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('project_boq_items')) {
            Schema::create('project_boq_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->string('kind', 10)->default('item'); // section | item
                $table->unsignedInteger('sort_order')->default(0);
                $table->string('code', 30)->nullable();
                $table->string('description', 500);
                $table->string('unit', 20)->nullable();
                $table->decimal('quantity', 15, 3)->default(0);
                $table->decimal('rate', 15, 2)->default(0);
                $table->foreignId('creator_id')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->index(['project_id', 'sort_order']);
            });
        }

        if (!Schema::hasTable('project_claims')) {
            Schema::create('project_claims', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->unsignedInteger('claim_no');
                $table->date('claim_date');
                $table->string('status', 15)->default('draft'); // draft | certified
                $table->decimal('retention_percent', 5, 2)->default(0); // snapshot at creation
                $table->decimal('gross_cumulative', 15, 2)->default(0);
                $table->decimal('previous_cumulative', 15, 2)->default(0);
                $table->decimal('gross_this_claim', 15, 2)->default(0);
                $table->decimal('retention_this_claim', 15, 2)->default(0);
                $table->decimal('net_due', 15, 2)->default(0);
                $table->string('notes', 500)->nullable();
                $table->timestamp('certified_at')->nullable();
                $table->unsignedBigInteger('certified_by')->nullable();
                $table->unsignedBigInteger('project_payment_id')->nullable(); // reserved: link to a Project Payment
                $table->foreignId('creator_id')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->unique(['project_id', 'claim_no']);
            });
        }

        if (!Schema::hasTable('project_claim_items')) {
            Schema::create('project_claim_items', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('claim_id')->index();
                $table->unsignedBigInteger('boq_item_id')->index();
                $table->decimal('contract_amount', 15, 2)->default(0);
                $table->decimal('cumulative_percent', 5, 2)->default(0);
                $table->decimal('cumulative_amount', 15, 2)->default(0);
                $table->decimal('previous_amount', 15, 2)->default(0);
                $table->decimal('this_amount', 15, 2)->default(0);
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->unique(['claim_id', 'boq_item_id']);
            });
        }

        if (!Schema::hasTable('project_retention_releases')) {
            Schema::create('project_retention_releases', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->date('release_date');
                $table->decimal('amount', 15, 2);
                $table->string('notes', 500)->nullable();
                $table->foreignId('creator_id')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_retention_releases');
        Schema::dropIfExists('project_claim_items');
        Schema::dropIfExists('project_claims');
        Schema::dropIfExists('project_boq_items');
        Schema::dropIfExists('project_boq_terms');
    }
};
