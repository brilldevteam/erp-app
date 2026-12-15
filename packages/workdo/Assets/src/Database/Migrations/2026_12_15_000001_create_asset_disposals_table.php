<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Assets that were sold or scrapped. A row is never deleted: undoing a disposal marks it voided, so the
 * history stays. active_asset_id is the asset id while the disposal counts and empty after an undo; being
 * unique, it lets an asset have only one active disposal even when two people press Dispose together.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('asset_disposals')) {
            return;
        }
        Schema::create('asset_disposals', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('asset_id')->index();
            $table->unsignedBigInteger('active_asset_id')->nullable()->unique();
            $table->date('disposal_date');
            $table->enum('disposal_type', ['sold', 'scrapped']);
            $table->decimal('proceeds', 15, 2)->default(0);
            $table->string('reason', 1000);
            $table->timestamp('voided_at')->nullable();
            $table->unsignedBigInteger('voided_by')->nullable();
            $table->unsignedBigInteger('creator_id')->nullable();
            $table->unsignedBigInteger('created_by')->index();
            $table->timestamps();

            $table->foreign('asset_id')->references('id')->on('assets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('asset_disposals');
    }
};
