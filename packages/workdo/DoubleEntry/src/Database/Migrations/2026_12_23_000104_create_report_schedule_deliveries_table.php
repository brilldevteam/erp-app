<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, item 65: one row per scheduled report, due date and recipient. The unique key makes
 * a second run of the daily command for the same day send nothing more.
 */
return new class extends Migration
{
    private const COLUMNS = ['id', 'schedule_id', 'created_by', 'due_date', 'recipient_id', 'status', 'reason', 'attempts', 'sent_at', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('report_schedule_deliveries')) {
            $missing = array_diff(self::COLUMNS, Schema::getColumnListing('report_schedule_deliveries'));
            if ($missing) {
                throw new RuntimeException('report_schedule_deliveries exists without: '.implode(', ', $missing));
            }

            return;
        }

        Schema::create('report_schedule_deliveries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('schedule_id');
            $table->unsignedBigInteger('created_by')->index();
            $table->date('due_date');
            $table->unsignedBigInteger('recipient_id');
            $table->string('status', 20)->default('pending');
            $table->text('reason')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['schedule_id', 'due_date', 'recipient_id'], 'report_delivery_once');
        });
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('report_schedule_deliveries');
        Schema::dropIfExists('report_schedule_deliveries');
    }
};
