<?php

namespace Workdo\BudgetPlanner\Database\Seeders;

use Workdo\BudgetPlanner\Models\BudgetPeriod;
use Illuminate\Database\Seeder;
use App\Models\Status;

class DemoBudgetPeriodSeeder extends Seeder
{
    public function run($userId): void
    {
        if (BudgetPeriod::where('created_by', $userId)->exists()) {
            return;
        }

        $budgetPeriods = [
            [
                'period_name' => 'Q1 2025 Budget',
                'financial_year' => '2025',
                'start_date' => '2025-01-01',
                'end_date' => '2025-03-31',
                'status' => 'active',
            ],
            [
                'period_name' => 'Q2 2025 Budget',
                'financial_year' => '2025',
                'start_date' => '2025-04-01',
                'end_date' => '2025-06-30',
                'status' => 'draft',
            ],
            [
                'period_name' => 'Q3 2025 Budget',
                'financial_year' => '2025',
                'start_date' => '2025-07-01',
                'end_date' => '2025-09-30',
                'status' => 'active',
            ],
            [
                'period_name' => 'Q4 2025 Budget',
                'financial_year' => '2025',
                'start_date' => '2025-10-01',
                'end_date' => '2025-12-31',
                'status' => 'approved',
            ],
            [
                'period_name' => 'Annual Budget 2025',
                'financial_year' => '2025',
                'start_date' => '2025-01-01',
                'end_date' => '2025-12-31',
                'status' => 'closed',
            ],
        ];

        foreach ($budgetPeriods as $period) {
            BudgetPeriod::create(array_merge($period, [
                'approved_by' => \App\Models\User::where('created_by', $userId)->inRandomOrder()->first()?->id,
                'creator_id' => $userId,
                'created_by' => $userId,
            ]));
        }
    }
}
