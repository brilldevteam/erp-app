<?php

namespace Workdo\Assets\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Models\Asset;

class DemoAssetDepreciationSeeder extends Seeder
{
    public function run($userId): void
    {
        if (AssetDepreciation::where('created_by', $userId)->exists()) {
            return;
        }
        
        $assets = Asset::where('created_by', $userId)->limit(10)->get();

        if ($assets->isEmpty()) {
            return;
        }

        $methods = ['straight_line', 'declining_balance', 'sum_of_years'];
        $usefulLives = [5, 7, 3];

        $today          = now();
        $prevMonthStart = $today->copy()->subMonth()->startOfMonth();
        $currMonthStart = $today->copy()->startOfMonth();
        $nextMonthStart = $today->copy()->addMonth()->startOfMonth();

        $assetArray = $assets->toArray();

        foreach ($assetArray as $index => $asset) {
            $purchaseCost = $asset['purchase_cost'] ?? 10000;
            $salvageValue = $purchaseCost * 0.1;
            $method = $methods[$index % 3];
            $usefulLife = $usefulLives[$index % 3];
            $isFullyDepreciated = in_array($index, [0, 3, 6]);

            // Distribute start dates: first 3 → prev month, next 4 → current month, last 3 → next month
            if ($index < 3) {
                $depreciationStartDate = $prevMonthStart->copy()->addDays(rand(0, $prevMonthStart->daysInMonth - 1));
            } elseif ($index < 7) {
                $depreciationStartDate = $currMonthStart->copy()->addDays(rand(0, $currMonthStart->daysInMonth - 1));
            } else {
                $depreciationStartDate = $nextMonthStart->copy()->addDays(rand(0, $nextMonthStart->daysInMonth - 1));
            }
            
            // Calculate annual depreciation based on method
            switch ($method) {
                case 'straight_line':
                    $annualDepreciation = ($purchaseCost - $salvageValue) / $usefulLife;
                    $accumulatedDepreciation = $isFullyDepreciated 
                        ? $purchaseCost - $salvageValue 
                        : ($purchaseCost - $salvageValue) / $usefulLife * min(2, $usefulLife);
                    break;
                case 'declining_balance':
                    $rate = 2 / $usefulLife;
                    $annualDepreciation = $purchaseCost * $rate;
                    $depreciableAmount = $purchaseCost;
                    $accumulatedDepreciation = 0;
                    for ($i = 0; $i < ($isFullyDepreciated ? $usefulLife : min(2, $usefulLife)); $i++) {
                        $currentDepreciation = $depreciableAmount * $rate;
                        $accumulatedDepreciation += $currentDepreciation;
                        $depreciableAmount -= $currentDepreciation;
                    }
                    break;
                case 'sum_of_years':
                    $sumOfYears = ($usefulLife * ($usefulLife + 1)) / 2;
                    $annualDepreciation = (($purchaseCost - $salvageValue) * $usefulLife) / $sumOfYears;
                    $yearsElapsed = $isFullyDepreciated ? $usefulLife : min(2, $usefulLife);
                    $accumulatedDepreciation = 0;
                    for ($i = 0; $i < $yearsElapsed; $i++) {
                        $accumulatedDepreciation += (($purchaseCost - $salvageValue) * ($usefulLife - $i)) / $sumOfYears;
                    }
                    break;
            }

            $accumulatedDepreciation = min($accumulatedDepreciation, $purchaseCost - $salvageValue);
            $bookValue = max($purchaseCost - $accumulatedDepreciation, $salvageValue);

            AssetDepreciation::create([
                'asset_id' => $asset['id'],
                'depreciation_method' => $method,
                'useful_life_years' => $usefulLife,
                'salvage_value' => $salvageValue,
                'annual_depreciation' => $annualDepreciation,
                'accumulated_depreciation' => $accumulatedDepreciation,
                'book_value' => $bookValue,
                'depreciation_start_date' => $depreciationStartDate,
                'last_calculated_date' => now(),
                'is_fully_depreciated' => $isFullyDepreciated,
                'notes' => ucfirst(str_replace('_', ' ', $method)) . ' depreciation method',
                'creator_id' => $userId,
                'created_by' => $userId,
            ]);
        }
    }
}
