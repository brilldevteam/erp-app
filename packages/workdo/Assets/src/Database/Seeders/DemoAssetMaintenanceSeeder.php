<?php

namespace Workdo\Assets\Database\Seeders;

use Illuminate\Database\Seeder;
use Workdo\Assets\Models\AssetMaintenance;
use Workdo\Assets\Models\Asset;
use Carbon\Carbon;

class DemoAssetMaintenanceSeeder extends Seeder
{
    public function run($userId): void
    {
        if (AssetMaintenance::where('created_by', $userId)->exists()) {
            return;
        }
        
        $assets = Asset::where('created_by', $userId)->limit(8)->get();

        if ($assets->isEmpty()) {
            return;
        }

        $base = Carbon::now()->subMonths(3)->startOfMonth();

        $maintenances = [
            ['maintenance_type' => 'preventive', 'title' => 'Quarterly System Check', 'description' => 'Regular system maintenance and updates', 'scheduled_date' => $base->copy()->addDays(14)->toDateString(), 'completed_date' => null, 'cost' => 150.00, 'technician_name' => 'Tech Support Team', 'status' => 'scheduled', 'priority' => 'medium', 'notes' => 'Standard preventive maintenance', 'next_maintenance_date' => $base->copy()->addDays(14)->addMonths(3)->toDateString()],
            ['maintenance_type' => 'corrective', 'title' => 'Screen Replacement', 'description' => 'Replace damaged screen', 'scheduled_date' => $base->copy()->addDays(19)->toDateString(), 'completed_date' => $base->copy()->addDays(21)->toDateString(), 'cost' => 350.00, 'technician_name' => 'John Repair', 'status' => 'completed', 'priority' => 'high', 'notes' => 'Screen was cracked, replaced successfully', 'next_maintenance_date' => null],
            ['maintenance_type' => 'preventive', 'title' => 'Annual Service', 'description' => 'Comprehensive annual maintenance', 'scheduled_date' => $base->copy()->addDays(0)->toDateString(), 'completed_date' => null, 'cost' => 500.00, 'technician_name' => 'Service Center', 'status' => 'scheduled', 'priority' => 'low', 'notes' => 'Scheduled annual service', 'next_maintenance_date' => $base->copy()->addDays(0)->addYear()->toDateString()],
            ['maintenance_type' => 'emergency', 'title' => 'System Crash Recovery', 'description' => 'Emergency repair after system failure', 'scheduled_date' => $base->copy()->addDays(9)->toDateString(), 'completed_date' => $base->copy()->addDays(9)->toDateString(), 'cost' => 800.00, 'technician_name' => 'Emergency IT Team', 'status' => 'completed', 'priority' => 'critical', 'notes' => 'System restored from backup', 'next_maintenance_date' => null],
            ['maintenance_type' => 'preventive', 'title' => 'Battery Replacement', 'description' => 'Replace aging battery', 'scheduled_date' => $base->copy()->addDays(4)->toDateString(), 'completed_date' => null, 'cost' => 120.00, 'technician_name' => 'Hardware Team', 'status' => 'in_progress', 'priority' => 'medium', 'notes' => 'Battery health below 80%', 'next_maintenance_date' => null],
            ['maintenance_type' => 'corrective', 'title' => 'Network Port Repair', 'description' => 'Fix damaged ethernet port', 'scheduled_date' => $base->copy()->addDays(24)->toDateString(), 'completed_date' => $base->copy()->addDays(25)->toDateString(), 'cost' => 75.00, 'technician_name' => 'Network Tech', 'status' => 'completed', 'priority' => 'medium', 'notes' => 'Port replaced and tested', 'next_maintenance_date' => null],
            ['maintenance_type' => 'preventive', 'title' => 'Software Updates', 'description' => 'Install latest security patches', 'scheduled_date' => $base->copy()->addDays(9)->toDateString(), 'completed_date' => null, 'cost' => 0.00, 'technician_name' => 'IT Department', 'status' => 'scheduled', 'priority' => 'high', 'notes' => 'Critical security updates', 'next_maintenance_date' => $base->copy()->addDays(9)->addMonths(1)->toDateString()],
            ['maintenance_type' => 'corrective', 'title' => 'Cooling Fan Replacement', 'description' => 'Replace noisy cooling fan', 'scheduled_date' => $base->copy()->addDays(27)->toDateString(), 'completed_date' => null, 'cost' => 95.00, 'technician_name' => 'Hardware Specialist', 'status' => 'scheduled', 'priority' => 'medium', 'notes' => 'Fan making unusual noise', 'next_maintenance_date' => null],
        ];

        foreach ($maintenances as $index => $maintenance) {
            $assetIndex = $index % $assets->count();

            AssetMaintenance::create(array_merge($maintenance, [
                'asset_id' => $assets[$assetIndex]->id,
                'creator_id' => $userId,
                'created_by' => $userId,
            ]));
        }
    }
}
