<?php

namespace Workdo\Assets\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\Assets\Models\AssetAssignment;
use Workdo\Assets\Models\Asset;
use App\Models\User;

class DemoAssetAssignmentSeeder extends Seeder
{
    public function run($userId): void
    {
        if (AssetAssignment::where('created_by', $userId)->exists()) {
            return;
        }

        $assets = Asset::where('created_by', $userId)->get();

        if ($assets->isEmpty()) {
            return;
        }

        $users = User::where('created_by', $userId)->where('type', '!=', 'super admin')->limit(5)->get();

        if ($users->isEmpty()) {
            return;
        }

        $today          = now();
        $prevMonthStart = $today->copy()->subMonth()->startOfMonth();
        $prevMonthEnd   = $today->copy()->subMonth()->endOfMonth();
        $currMonthStart = $today->copy()->startOfMonth();
        $currMonthEnd   = $today->copy()->endOfMonth();
        $nextMonthStart = $today->copy()->addMonth()->startOfMonth();
        $nextMonthEnd   = $today->copy()->addMonth()->endOfMonth();

        $assignments = [];

        // Previous month: 5 records — 3 active, 2 returned
        $prevStatuses = array_merge(array_fill(0, 3, 'active'), array_fill(0, 2, 'returned'));
        for ($i = 0; $i < 5; $i++) {
            $assignedDate       = $prevMonthStart->copy()->addDays(rand(0, 20));
            $expectedReturnDate = $assignedDate->copy()->addDays(rand(5, 15));
            if ($expectedReturnDate->gt($prevMonthEnd)) {
                $expectedReturnDate = $prevMonthEnd->copy();
            }
            $status = $prevStatuses[$i];
            $assignments[] = [
                'assigned_date'          => $assignedDate->format('Y-m-d'),
                'expected_return_date'   => $expectedReturnDate->format('Y-m-d'),
                'returned_date'          => $status === 'returned' ? $expectedReturnDate->copy()->addDay()->format('Y-m-d') : null,
                'condition_on_assignment'=> ['excellent', 'good', 'fair', 'poor'][rand(0, 3)],
                'condition_on_return'    => $status === 'returned' ? ['excellent', 'good', 'fair'][rand(0, 2)] : null,
                'assignment_notes'       => 'Previous month equipment assignment.',
                'return_notes'           => $status === 'returned' ? 'Returned in good condition.' : null,
                'status'                 => $status,
            ];
        }

        // Current month: 10 records — 6 active, 4 returned
        $currStatuses = array_merge(array_fill(0, 6, 'active'), array_fill(0, 4, 'returned'));
        for ($i = 0; $i < 10; $i++) {
            $assignedDate       = $currMonthStart->copy()->addDays(rand(0, 20));
            $expectedReturnDate = $assignedDate->copy()->addDays(rand(5, 15));
            if ($expectedReturnDate->gt($currMonthEnd)) {
                $expectedReturnDate = $currMonthEnd->copy();
            }
            $status = $currStatuses[$i];
            $assignments[] = [
                'assigned_date'          => $assignedDate->format('Y-m-d'),
                'expected_return_date'   => $expectedReturnDate->format('Y-m-d'),
                'returned_date'          => $status === 'returned' ? $expectedReturnDate->copy()->addDay()->format('Y-m-d') : null,
                'condition_on_assignment'=> ['excellent', 'good', 'fair', 'poor'][rand(0, 3)],
                'condition_on_return'    => $status === 'returned' ? ['excellent', 'good', 'fair'][rand(0, 2)] : null,
                'assignment_notes'       => 'Current month equipment assignment.',
                'return_notes'           => $status === 'returned' ? 'Returned in good condition.' : null,
                'status'                 => $status,
            ];
        }

        // Next month: 5 records — all active
        for ($i = 0; $i < 5; $i++) {
            $assignedDate       = $nextMonthStart->copy()->addDays(rand(0, 20));
            $expectedReturnDate = $assignedDate->copy()->addDays(rand(5, 15));
            if ($expectedReturnDate->gt($nextMonthEnd)) {
                $expectedReturnDate = $nextMonthEnd->copy();
            }
            $assignments[] = [
                'assigned_date'          => $assignedDate->format('Y-m-d'),
                'expected_return_date'   => $expectedReturnDate->format('Y-m-d'),
                'returned_date'          => null,
                'condition_on_assignment'=> ['excellent', 'good', 'fair', 'poor'][rand(0, 3)],
                'condition_on_return'    => null,
                'assignment_notes'       => 'Next month planned equipment assignment.',
                'return_notes'           => null,
                'status'                 => 'active',
            ];
        }

        foreach ($assignments as $index => $assignment) {
            AssetAssignment::create(array_merge($assignment, [
                'asset_id'   => $assets[$index % $assets->count()]->id,
                'user_id'    => $users[$index % $users->count()]->id,
                'assigned_by'=> $userId,
                'returned_by'=> isset($assignment['returned_date']) ? $userId : null,
                'creator_id' => $userId,
                'created_by' => $userId,
            ]));
        }
    }
}
