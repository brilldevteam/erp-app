<?php

use Illuminate\Database\Migrations\Migration;

/*
 * The original platform (v8.7) changed attendances.clock_in/clock_out to TIME by dropping and re-adding the columns.
 * That would delete every recorded clock time. Our staff time clock stores full date-times
 * (night shifts, intervals, abnormal-session checks), so this migration is kept as a no-op.
 */
return new class extends Migration
{
    public function up(): void
    {
    }

    public function down(): void
    {
    }
};
