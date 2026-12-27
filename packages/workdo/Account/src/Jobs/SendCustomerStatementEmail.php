<?php

namespace Workdo\Account\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Workdo\Account\Services\StatementEmailSender;

/**
 * Kept for a server that runs a queue worker. Live has none, so the request is sent by StatementEmailSender
 * after the response, and retries come from the command finance:send-statement-emails. All checks, the claim
 * and the try count live in StatementEmailSender, so running this job twice still sends once.
 */
class SendCustomerStatementEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public int $logId)
    {
        $this->onQueue('emails');
    }

    public function handle(StatementEmailSender $sender): void
    {
        $sender->send($this->logId);
    }
}
