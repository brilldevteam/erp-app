<?php

namespace Workdo\HrAdvanced\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use Workdo\HrAdvanced\Models\HrExitCase;
use Workdo\HrAdvanced\Services\Exit\ExitCaseService;

/**
 * Daily 07:00. Opens the exit clearance for approved exit cases whose last working day is within clearance_open_days_before (company
 * setting): creates the clearance form draft and one task per department (due = today + clearance_sla_days). The form stays a draft
 * until HR submits it (the command has nobody to sign for the employee). Safe to run twice: a case with a live clearance form is skipped.
 */
class ExitClearanceCommand extends Command
{
    protected $signature = 'hra:exit-clearance {--company= : Only this company id} {--dry-run : List the cases that would open, save nothing}';

    protected $description = 'Open the exit clearance form and department tasks for exits that are close to their last working day';

    public function handle(ExitCaseService $service): int
    {
        $company = $this->option('company');
        if ($company !== null && !ctype_digit((string) $company)) {
            $this->error('--company must be a company id.');

            return self::INVALID;
        }
        if (!Schema::hasTable('hra_exit_cases')) {
            $this->warn('HR Advanced exit tables are missing: run the migrations.');

            return self::SUCCESS;
        }
        $dry = (bool) $this->option('dry-run');
        $opened = 0;
        $failed = 0;

        $companies = HrExitCase::query()->where('status', 'clearance')->when($company !== null, fn ($q) => $q->where('created_by', (int) $company))
            ->distinct()->pluck('created_by');
        foreach ($companies as $companyId) {
            $owner = User::find($companyId);
            if (!$owner) {
                continue;
            }
            foreach ($service->dueForClearance((int) $companyId) as $case) {
                if ($dry) {
                    $this->line('Would open clearance: company ' . $companyId . ', case ' . $case->id);
                    $opened++;
                    continue;
                }
                try {
                    $service->openClearance((int) $companyId, $owner, $case, null, true);
                    $opened++;
                } catch (\Throwable $e) {
                    $failed++;
                    report($e);
                }
            }
        }
        $this->info(sprintf('%s: %d clearance(s) %s, %d failed.', $dry ? 'Dry run' : 'Done', $opened, $dry ? 'would open' : 'opened', $failed));

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
