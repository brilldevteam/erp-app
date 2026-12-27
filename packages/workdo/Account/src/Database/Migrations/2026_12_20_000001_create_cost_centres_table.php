<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The company's own list of cost centres (a branch, a department, a project). Income and expense lines can be tagged with one. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cost_centres')) {
            return;
        }

        Schema::create('cost_centres', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20);
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('creator_id')->nullable()->index();
            $table->foreignId('created_by')->index();
            $table->timestamps();

            $table->unique(['created_by', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cost_centres');
    }
};
