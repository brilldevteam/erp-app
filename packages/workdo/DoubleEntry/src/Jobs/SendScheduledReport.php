<?php

namespace Workdo\DoubleEntry\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Workdo\DoubleEntry\Services\ScheduledReportSender;

/**
 * Kept for a server that runs a queue worker. Live has none: the command finance:send-report-schedules sends
 * each delivery directly through ScheduledReportSender, which holds the claim, every check and the try count,
 * so running this job twice still sends once.
 */
class SendScheduledReport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('emails');
    }

    public function handle(ScheduledReportSender $sender): void
    {
        $sender->send($this->deliveryId);
    }
}
