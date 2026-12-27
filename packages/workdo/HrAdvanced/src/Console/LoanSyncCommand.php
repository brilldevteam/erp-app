<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Services\Money\LoanPayrollService;

class LoanSyncCommand extends Command
{
    protected $signature = 'hra:loan-sync {--company= : Only this company id}';

    protected $description = 'Reconcile loans with payroll (instalments deducted or reversed, loans closed at zero) and create the pending payroll deductions';

    public function handle(LoanPayrollService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $paid = $reversed = $synced = 0;
        foreach ($service->companiesWithLoans($company !== null ? (int) $company : null) as $companyId) {
            try {
                $result = $service->syncFromPayroll($companyId);
                $paid += $result['paid'];
                $reversed += $result['reversed'];
                $synced += $result['loans_synced'];
            } catch (\Throwable $e) {
                // One company's problem must not stop the others.
                report($e);
                $this->warn('Company ' . $companyId . ' failed: ' . get_class($e));
            }
        }
        $this->info(sprintf('Done: %d instalments marked paid, %d reversed, %d loans refreshed.', $paid, $reversed, $synced));

        return self::SUCCESS;
    }
}
