<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Services\Leave\OnLeaveSync;

class LeaveSyncCommand extends Command
{
    protected $signature = 'hra:leave-sync {--company= : Only this company id} {--dry-run : Show what would change, save nothing}';

    protected $description = 'Set employees on leave / back to working from approved leave, and raise due-back, overdue and expiry-overlap alerts';

    public function handle(OnLeaveSync $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $dry = (bool) $this->option('dry-run');
        $result = $service->run($company !== null ? (int) $company : null, null, $dry);

        $this->info(sprintf('%s: %d set on leave, %d set back to working, %d alerts %s.', $dry ? 'Dry run' : 'Done', $result['set_on_leave'], $result['set_working'], $result['alerts'], $dry ? 'would be raised' : 'raised'));

        return self::SUCCESS;
    }
}
