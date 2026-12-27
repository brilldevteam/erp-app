<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Services\Approval\EscalationService;

class ApprovalEscalationCommand extends Command
{
    protected $signature = 'hra:approval-escalations {--company= : Only this company id}';

    protected $description = 'Remind approvers of overdue approval steps, then escalate them (working days, per company settings)';

    public function handle(EscalationService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $result = $service->run($company !== null ? (int) $company : null);
        $this->info(sprintf('Done: %d reminded, %d escalated.', $result['reminded'], $result['escalated']));

        return self::SUCCESS;
    }
}
