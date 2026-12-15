<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Construction variation orders: approved changes to the BOQ (new lines, or more/less of an existing line).
 * New tables, plus one nullable column on project_boq_items to mark lines a variation added.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('project_variations')) {
            Schema::create('project_variations', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->unsignedInteger('vo_no');
                $table->string('title', 200);
                $table->string('notes', 1000)->nullable();
                $table->string('status', 15)->default('draft'); // draft | approved | rejected
                $table->decimal('total_amount', 15, 2)->default(0); // set when approved
                $table->timestamp('decided_at')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->foreignId('creator_id')->nullable();
                $table->foreignId('created_by')->index();
                $table->timestamps();
                $table->unique(['project_id', 'vo_no']);
            });
        }

        if (!Schema::hasTable('project_variation_lines')) {
            Schema::create('project_variation_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('variation_id')->index();
                $table->string('action', 10); // add | adjust
                $table->unsignedBigInteger('boq_item_id')->nullable()->index(); // adjust: the line changed
                $table->unsignedBigInteger('applied_boq_item_id')->nullable(); // add: the line created on approval
                $table->string('code', 30)->nullable();
                $table->string('description', 500);
                $table->string('unit', 20)->nullable();
                $table->decimal('quantity', 15, 3); // add: quantity; adjust: change (negative = omission)
                $table->decimal('rate', 15, 2)->default(0);
                $table->decimal('amount', 15, 2)->default(0); // quantity x rate, fixed on approval
                $table->foreignId('created_by')->index();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('project_boq_items') && !Schema::hasColumn('project_boq_items', 'variation_id')) {
            Schema::table('project_boq_items', function (Blueprint $table) {
                $table->unsignedBigInteger('variation_id')->nullable()->after('project_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('project_boq_items', 'variation_id')) {
            Schema::table('project_boq_items', fn (Blueprint $t) => $t->dropColumn('variation_id'));
        }
        Schema::dropIfExists('project_variation_lines');
        Schema::dropIfExists('project_variations');
    }
};
