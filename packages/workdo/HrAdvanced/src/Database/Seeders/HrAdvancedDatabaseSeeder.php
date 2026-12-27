<?php

namespace Workdo\HrAdvanced\Database\Seeders;

use Illuminate\Database\Seeder;

class HrAdvancedDatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PermissionTableSeeder::class);
        $this->call(DocumentTypeSeeder::class);
        $this->call(LeavePolicySeeder::class);
        // Release 3: the approval chains must exist before the form templates that name them.
        if (class_exists(ApprovalChainSeeder::class)) {
            $this->call(ApprovalChainSeeder::class);
        }
        $this->call(FormTemplateSeeder::class);
    }
}
