<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Services\DocumentAlertService;

class DocumentAlertsCommand extends Command
{
    protected $signature = 'hra:document-alerts {--company= : Only this company id} {--dry-run : Show what would be sent, save nothing}';

    protected $description = 'Notify HR (and at 30 days the employee and superior) about employee documents that are expiring or expired';

    public function handle(DocumentAlertService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $dry = (bool) $this->option('dry-run');
        $result = $service->run($company !== null ? (int) $company : null, $dry);

        if ($dry && $result['items']) {
            $this->table(['Document', 'Employee', 'Threshold', 'Recipient', 'User'], array_map(fn ($i) => [$i['document_id'], $i['employee'], $i['threshold'], $i['recipient_type'], $i['user_id']], $result['items']));
        }
        $this->info(sprintf('%s: %d documents due, %d alerts %s, %d already sent.', $dry ? 'Dry run' : 'Done', $result['documents'], $result['sent'], $dry ? 'would be sent' : 'sent', $result['skipped']));

        return self::SUCCESS;
    }
}
