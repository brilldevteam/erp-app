<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Workdo\HrAdvanced\Models\HrSalaryHistory;
use Workdo\HrAdvanced\Services\Money\SalaryChangeService;

class SalarySyncCommand extends Command
{
    protected $signature = 'hra:salary-sync {--company= : Only this company id}';

    protected $description = 'Create or refresh the payroll adjustments for salary changes and increments (pro-rata from the effective date)';

    public function handle(SalaryChangeService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        $created = $updated = $cancelled = 0;
        $companies = HrSalaryHistory::query()->when($company !== null, fn ($q) => $q->where('created_by', (int) $company))->distinct()->pluck('created_by');
        foreach ($companies as $companyId) {
            try {
                $result = $service->syncCompany((int) $companyId);
                $created += $result['created'];
                $updated += $result['updated'];
                $cancelled += $result['cancelled'];
            } catch (\Throwable $e) {
                // One company's problem must not stop the others.
                report($e);
                $this->warn('Company ' . $companyId . ' failed: ' . get_class($e));
            }
        }
        $this->info(sprintf('Done: %d salary adjustments created, %d updated, %d cancelled.', $created, $updated, $cancelled));

        return self::SUCCESS;
    }
}
