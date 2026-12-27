<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('hra_push_subscriptions')) {
            // One row per browser or phone that a user switched push notifications on for.
            Schema::create('hra_push_subscriptions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                // sha256 of the endpoint: the endpoint itself is a secret URL and is stored encrypted (so it cannot be indexed).
                $table->string('endpoint_hash', 64);
                $table->text('endpoint');
                $table->text('p256dh'); // encrypted by the model
                $table->text('auth'); // encrypted by the model
                $table->string('user_agent', 255)->nullable();
                $table->unsignedTinyInteger('failures')->default(0);
                $table->dateTime('last_success_at')->nullable();
                $table->foreignId('creator_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('created_by')->constrained('users')->cascadeOnDelete();
                $table->timestamps();

                // A browser belongs to one user at a time: signing in as someone else and subscribing moves the row.
                $table->unique('endpoint_hash', 'hra_push_endpoint_unique');
                $table->index(['created_by', 'user_id'], 'hra_push_company_user_idx');
                $table->index('user_id', 'hra_push_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('hra_push_subscriptions');
    }
};
