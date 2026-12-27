<?php

use App\Support\MigrationGuard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Finance phase 2, item 22: one row per customer statement email, queued then sent or failed.
 * Sending is switched off (statement_email_enabled) and also needs the provisional server lock open.
 */
return new class extends Migration
{
    private const COLUMNS = ['id', 'created_by', 'customer_id', 'sent_by', 'recipient', 'start_date', 'end_date',
        'status', 'attempts', 'last_error', 'sent_at', 'created_at', 'updated_at'];

    public function up(): void
    {
        if (Schema::hasTable('statement_email_logs')) {
            $missing = array_diff(self::COLUMNS, Schema::getColumnListing('statement_email_logs'));
            if ($missing) {
                throw new RuntimeException('statement_email_logs exists without: '.implode(', ', $missing));
            }

            return;
        }

        Schema::create('statement_email_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('created_by')->index();
            $table->unsignedBigInteger('customer_id')->index(); // the customer's user id, as on invoices
            $table->unsignedBigInteger('sent_by')->nullable();
            $table->string('recipient');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->string('status', 20)->default('queued');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // Never drop data on rollback: stop while the table or column below holds any.
        MigrationGuard::refuseDropWithData('statement_email_logs');
        Schema::dropIfExists('statement_email_logs');
    }
};
