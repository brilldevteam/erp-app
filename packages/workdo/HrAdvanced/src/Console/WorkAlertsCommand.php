<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Services\Reports\WorkAlertService;

class WorkAlertsCommand extends Command
{
    protected $signature = 'hra:work-alerts {--company= : Only this company id} {--dry-run : Show what would be sent, save nothing}';

    protected $description = 'Notify HR (and the superior for contracts) about overdue exit clearance tasks, contracts ending in 30 days and loan instalments in arrears';

    public function handle(WorkAlertService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $dry = (bool) $this->option('dry-run');
        $result = $service->run($company !== null ? (int) $company : null, $dry);

        if ($dry && $result['items']) {
            $this->table(['Kind', 'Source', 'Employee', 'Recipient', 'User'], array_map(fn ($i) => [$i['kind'], $i['source_id'], $i['employee_id'], $i['recipient_type'], $i['user_id']], $result['items']));
        }
        $this->info(sprintf('%s: %d items due, %d alerts %s, %d already sent.', $dry ? 'Dry run' : 'Done', $result['due'], $result['sent'], $dry ? 'would be sent' : 'sent', $result['skipped']));

        return self::SUCCESS;
    }
}
