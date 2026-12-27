<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote')->hourly();

Schedule::command('bulk-imports:cleanup')->daily();

// Finance emails (G1, Shakir #22 and #65), sent without a queue worker; they need the cron entry for
// schedule:run. Nothing is sent while a company's switch is off or the email server lock (FINANCE_EMAIL_DELIVERY)
// is closed, which is the live default. Reports are due at 06:00 in config('provisional.email_timezone').
Schedule::command('finance:send-report-schedules')->everyFiveMinutes()->withoutOverlapping(30);
Schedule::command('finance:send-statement-emails')->everyFiveMinutes()->withoutOverlapping(30);
