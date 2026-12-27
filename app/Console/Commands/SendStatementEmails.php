<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Workdo\Account\Models\StatementEmailLog;
use Workdo\Account\Services\StatementEmailSender;

/**
 * Finance G1 (Shakir #22): retries customer statement emails without a queue worker. Runs from cron every
 * 5 minutes: marks rows stuck in "sending" as "unknown" (never resent automatically), sends retrying rows whose
 * wait has passed, and removes finished rows older than 12 months. Sends nothing while the switch is off or the
 * email server lock is closed (the sender checks again for every row).
 */
class SendStatementEmails extends Command
{
    protected $signature = 'finance:send-statement-emails {--limit=20 : Most emails sent in one run}';

    protected $description = 'Retry customer statement emails and recover stuck ones';

    public function handle(StatementEmailSender $sender): int
    {
        $stale = $sender->recoverStale();
        $sent = 0;
        foreach ($sender->dueRetries(null, max(1, (int) $this->option('limit'))) as $id) {
            $sent += $sender->send($id) === 'sent' ? 1 : 0;
        }
        StatementEmailLog::whereIn('status', ['sent', 'failed', 'skipped', 'unknown', 'cancelled'])->where('created_at', '<', now()->subMonths(12))->delete();
        $this->info("Sent {$sent}, marked unknown {$stale}.");

        return self::SUCCESS;
    }
}
