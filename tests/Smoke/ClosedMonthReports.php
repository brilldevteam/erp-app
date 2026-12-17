<?php

namespace Tests\Smoke;

use Illuminate\Support\Facades\DB;
use Workdo\DoubleEntry\Services\BalanceSheetService;
use Workdo\DoubleEntry\Services\FinanceReports\FinanceReportRegistry;
use Workdo\DoubleEntry\Services\ProfitLossService;
use Workdo\DoubleEntry\Services\TrialBalanceService;

/** What the reports say about a month, to compare before and after a correction. */
trait ClosedMonthReports
{
    /** @return array<string, string> report => its content */
    private function reportsOf(string $from, string $to, array $skip = []): array
    {
        $reports = [
            'trial balance' => app(TrialBalanceService::class)->generateTrialBalance($from, $to),
            'profit and loss' => app(ProfitLossService::class)->generateProfitLoss($from, $to),
            'balances' => collect(app(BalanceSheetService::class)->calculateAllAccountBalances($to))->toArray(),
        ];
        foreach (FinanceReportRegistry::definitions() as $key => $definition) {
            if ($definition['filters'] !== 'none' && !in_array($key, $skip, true)) {
                $reports[$key] = $this->getJson(route('double-entry.reports.finance.show', ['report' => $key, 'from_date' => $from, 'to_date' => $to, 'as_of_date' => $to]))->assertOk()->json();
            }
        }

        return array_map(fn ($report) => json_encode($report), $reports);
    }

    private function closeThrough(int $company, string $lastDay): void
    {
        DB::table('accounting_period_locks')->updateOrInsert(['company_id' => $company], ['closed_from' => '2000-01-01', 'closed_through' => $lastDay]);
    }
}
