<?php

namespace Workdo\DoubleEntry\Services;

use App\Mail\CommonEmailWithAttachment;
use App\Models\User;
use App\Support\MailErrorText;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;
use Workdo\DoubleEntry\Models\ReportSchedule;
use Workdo\DoubleEntry\Models\ReportScheduleDelivery;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;

/**
 * Finance G1 (Shakir #65): sends scheduled report emails without a queue worker. The command
 * finance:send-report-schedules (cron, every 5 minutes) calls send() for each due delivery, one at a time.
 *
 * Statuses: pending -> sending -> sent; a failure before the mail server accepted the message becomes retrying
 * (up to MAX_TRIES, then failed); skipped when the recipient, report or switch no longer allows it. A row left in
 * sending for STALE_MINUTES becomes unknown and is never resent automatically. The report is built as the
 * recipient, so it holds only rows that person may see; the acting user is restored afterwards.
 */
class ScheduledReportSender
{
    public const MAX_TRIES = 3;

    public const STALE_MINUTES = 15;

    public const BACKOFF = [1 => 5, 2 => 15];

    public const MAX_ATTACHMENT_BYTES = 10 * 1024 * 1024;

    public function __construct(private ReportSchedules $schedules, private FinanceReportExcel $excel)
    {
    }

    public function recoverStale(): int
    {
        return ReportScheduleDelivery::where('status', 'sending')->where('updated_at', '<', now()->subMinutes(self::STALE_MINUTES))
            ->update(['status' => 'unknown', 'reason' => __('Sending stopped before the result was saved. The email may or may not have been delivered: check with the recipient before sending again.')]);
    }

    /** Pending rows and retrying rows whose wait has passed, oldest first. */
    public function due(int $limit = 20): array
    {
        return ReportScheduleDelivery::whereIn('status', ['pending', 'retrying'])->where('attempts', '<', self::MAX_TRIES)
            ->orderBy('id')->limit($limit * 3)->get(['id', 'status', 'attempts', 'updated_at'])
            ->filter(fn ($d) => $d->status === 'pending' || $d->updated_at <= now()->subMinutes(self::BACKOFF[(int) $d->attempts] ?? 15))
            ->take($limit)->pluck('id')->all();
    }

    /** Send one delivery. Returns the status it ends in (or null when another process has it). */
    public function send(int $deliveryId): ?string
    {
        $claimed = ReportScheduleDelivery::whereKey($deliveryId)->whereIn('status', ['pending', 'retrying'])->where('attempts', '<', self::MAX_TRIES)
            ->update(['status' => 'sending', 'attempts' => DB::raw('attempts + 1'), 'reason' => null, 'updated_at' => now()]);
        if (!$claimed) {
            return null;
        }
        $delivery = ReportScheduleDelivery::with('schedule')->findOrFail($deliveryId);
        $schedule = $delivery->schedule;
        $recipientId = (int) $delivery->recipient_id;
        $reasons = !$schedule ? [__('The schedule no longer exists.')] : $this->refusals($schedule, $recipientId);
        if ($reasons) {
            $delivery->update(['status' => 'skipped', 'reason' => implode(' ', $reasons)]);

            return 'skipped';
        }

        try {
            $this->mail($schedule, User::findOrFail($recipientId), $delivery->due_date->toDateString());
            $delivery->update(['status' => 'sent', 'sent_at' => now(), 'reason' => null]);

            return 'sent';
        } catch (Throwable $exception) {
            $final = (int) $delivery->attempts >= self::MAX_TRIES;
            $delivery->update(['status' => $final ? 'failed' : 'retrying', 'reason' => MailErrorText::clean($exception->getMessage())]);
            report($exception);

            return $delivery->status;
        }
    }

    /** Everything that stops a send, read again now: schedule, switch and lock, recipient rights, approved report. */
    public function refusals(ReportSchedule $schedule, int $recipientId): array
    {
        $reasons = [];
        if (!$schedule->is_active) {
            $reasons[] = __('The schedule is switched off.');
        }
        if (!ReportSchedules::enabled((int) $schedule->created_by)) {
            $reasons[] = __('Scheduled report emails are switched off or locked on this server.');
        }
        if (!ReportSchedules::schedulable($schedule->report)) {
            $reasons[] = __('This report cannot be emailed on a schedule.');
        }

        return array_merge($reasons, $this->schedules->refusals($schedule, $recipientId));
    }

    /**
     * Build the report as $recipient and email it to $recipient. Throws on failure. Used for scheduled sends and
     * for the test send (where the recipient is the person who clicked).
     */
    public function mail(ReportSchedule $schedule, User $recipient, string $runDate): void
    {
        $previous = Auth::user();
        $path = null;
        try {
            Auth::setUser($recipient);
            $filters = $this->schedules->filters($schedule, $runDate);
            $report = FinanceReportRegistry::run($schedule->report, $filters);
            $path = $this->excel->file($report);
            if (filesize($path) > self::MAX_ATTACHMENT_BYTES) {
                throw new \RuntimeException(__('The report file is too large to email.'));
            }
            SetConfigEmail((int) $schedule->created_by);
            $subject = $report['title'].' - '.$report['period'];
            $html = '<p>'.e(__('Hello')).' '.e($recipient->name).',</p><p>'.e(__('Your scheduled report is attached.')).'</p>'
                .'<p><strong>'.e($report['title']).'</strong><br>'.e($report['period']).'</p>';
            Mail::to($recipient->email)->send(new CommonEmailWithAttachment(
                (object) ['from' => config('mail.from.name'), 'subject' => $subject, 'content' => $html],
                (int) $schedule->created_by, $schedule->report.'-'.$runDate.'.xlsx', (string) file_get_contents($path),
            ));
        } finally {
            $previous ? Auth::setUser($previous) : Auth::forgetGuards();
            if ($path && is_file($path)) {
                @unlink($path);
            }
        }
    }
}
