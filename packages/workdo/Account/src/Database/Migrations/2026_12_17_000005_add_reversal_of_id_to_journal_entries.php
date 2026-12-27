<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A reversal names the journal it reverses. Unique: a journal is reversed once. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('journal_entries', 'reversal_of_id')) {
            return;
        }
        Schema::table('journal_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('reversal_of_id')->nullable()->unique();
        });

        // Manual reversals made so far keep the id of their original in reference_id.
        DB::table('journal_entries')->where('entry_type', 'manual')->where('reference_type', 'Manual Journal Reversal')->where('status', 'reversed')
            ->whereNotNull('reference_id')->groupBy('reference_id')->selectRaw('MIN(id) as id, reference_id')->get()
            ->each(fn ($row) => DB::table('journal_entries')->where('id', $row->id)->update(['reversal_of_id' => $row->reference_id]));
    }

    public function down(): void
    {
        Schema::table('journal_entries', fn (Blueprint $table) => $table->dropColumn('reversal_of_id'));
    }
};
