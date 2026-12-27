<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One row for each company: the months from closed_from to closed_through are closed. Both empty = nothing is closed. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('accounting_period_locks')) {
            Schema::create('accounting_period_locks', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('company_id')->unique();
                $table->date('closed_from')->nullable();
                $table->date('closed_through')->nullable();
                $table->timestamps();
            });
        }

        // The row is what a posting and a closing lock, so it has to exist before the first of them.
        DB::table('accounting_period_locks')->insertOrIgnore(
            DB::table('users')->where('type', 'company')->pluck('id')
                ->map(fn ($id) => ['company_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all()
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_period_locks');
    }
};
