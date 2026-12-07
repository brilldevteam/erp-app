<?php

namespace Workdo\AIBusinessAdvisor\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Workdo\AIBusinessAdvisor\Services\AdvisorRunService;

class GenerateAIInsightsCommand extends Command
{
    protected $signature = 'ai-advisor:generate {user?}';
    protected $description = 'Generate daily AI business insights for all companies or a specific user';

    public function handle(AdvisorRunService $advisor): int
    {
        if (!AdvisorRunService::enabled()) {
            $this->warn('AI Advisor is disabled at superadmin level. Aborting.');
            return self::SUCCESS;
        }

        $companyIds = User::where('type', 'company')
            ->where('is_disable', 0)
            ->when($this->argument('user'), fn ($query, $id) => $query->where('id', $id))
            ->pluck('id');

        $calledAi = false;

        foreach ($companyIds as $companyId) {
            // Short pause between companies that really called the AI, to avoid rate limits.
            if ($calledAi) {
                sleep(3);
            }

            $status = $advisor->run($companyId);
            $calledAi = in_array($status, [AdvisorRunService::DONE, AdvisorRunService::FAILED], true);
            $this->line("Company {$companyId}: {$status}");
        }

        return self::SUCCESS;
    }
}
