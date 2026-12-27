<?php

namespace App\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Models\ReportScheduleDelivery;
use Workdo\DoubleEntry\Services\ReportSchedules;
use Workdo\DoubleEntry\Services\ScheduledReportSender;

/**
 * Finance phase 2, item 65 (G1): send the scheduled report emails that are due. Runs from cron every 5 minutes;
 * no queue worker is needed. Each run:
 * 1. marks deliveries stuck in "sending" as "unknown" (never resent automatically);
 * 2. creates one delivery per schedule, due date and recipient (a unique key: a date is never sent twice) for
 *    today, once it is past the send hour in the email time zone, and for up to CATCH_UP_DAYS missed days that
 *    fall on or after the schedule was created;
 * 3. sends pending and due retrying deliveries directly, one at a time;
 * 4. removes delivery rows older than 12 months.
 * Does nothing for a company whose switch is off, and nothing at all while the email server lock is closed.
 */
class SendReportSchedules extends Command
{
    public const CATCH_UP_DAYS = 3;

    protected $signature = 'finance:send-report-schedules {--date= : Only this due date (Y-m-d), ignoring the send hour} {--limit=20 : Most emails sent in one run}';

    protected $description = 'Send the finance report emails that are due (scheduled reports)';

    public function handle(ReportSchedules $schedules, ScheduledReportSender $sender): int
    {
        $stale = $sender->recoverStale();
        $created = 0;
        $skipped = 0;

        ReportSchedule::where('is_active', true)->orderBy('id')->each(function (ReportSchedule $schedule) use ($schedules, $sender, &$created, &$skipped) {
            if (!ReportSchedules::enabled((int) $schedule->created_by)) {
                return;
            }
            foreach ($this->dates($schedule) as $date) {
                if ($schedules->nextDue($schedule, $date) !== $date) {
                    continue;
                }
                foreach (array_unique(array_map('intval', (array) $schedule->recipient_ids)) as $recipientId) {
                    $inserted = DB::table('report_schedule_deliveries')->insertOrIgnore([
                        'schedule_id' => $schedule->id, 'created_by' => $schedule->created_by, 'due_date' => $date, 'recipient_id' => $recipientId,
                        'status' => 'pending', 'attempts' => 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                    if (!$inserted) {
                        continue;   // already handled for this date
                    }
                    $created++;
                    $reasons = $sender->refusals($schedule, $recipientId);
                    if ($reasons) {
                        ReportScheduleDelivery::where(['schedule_id' => $schedule->id, 'due_date' => $date, 'recipient_id' => $recipientId])
                            ->update(['status' => 'skipped', 'reason' => implode(' ', $reasons)]);
                        $skipped++;
                    }
                }
            }
        });

        $sent = 0;
        foreach ($sender->due(max(1, (int) $this->option('limit'))) as $id) {
            $sent += $sender->send($id) === 'sent' ? 1 : 0;
        }
        ReportScheduleDelivery::where('due_date', '<', now()->subMonths(12)->toDateString())->delete();

        $this->info("Created {$created}, skipped {$skipped}, sent {$sent}, marked unknown {$stale}.");

        return self::SUCCESS;
    }

    /** The due dates to consider for $schedule in this run. */
    private function dates(ReportSchedule $schedule): array
    {
        if ($this->option('date')) {
            return [CarbonImmutable::parse($this->option('date'))->toDateString()];
        }
        $zone = (string) config('provisional.email_timezone', 'Asia/Qatar');
        $now = CarbonImmutable::now($zone);
        $first = CarbonImmutable::parse($schedule->created_at)->setTimezone($zone)->startOfDay();
        $dates = [];
        for ($i = self::CATCH_UP_DAYS; $i >= 0; $i--) {
            $day = $now->subDays($i)->startOfDay();
            if ($day < $first || ($i === 0 && $now->hour < (int) config('provisional.report_send_hour', 6))) {
                continue;
            }
            $dates[] = $day->toDateString();
        }

        return $dates;
    }
}
