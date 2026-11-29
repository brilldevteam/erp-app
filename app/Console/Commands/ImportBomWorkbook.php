<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Workdo\ProductService\Services\BomImportService;

class ImportBomWorkbook extends Command
{
    protected $signature = 'bom:import {file : Path to the product list and BoM workbook}
                            {--company= : ID of the company (tenant) user to import into}
                            {--dry-run : Check the workbook and report problems without saving anything}';

    protected $description = 'Import the product master, menu items and recipes (Bill of Materials) from an Excel workbook';

    public function handle(BomImportService $importer): int
    {
        $file = $this->argument('file');
        $company = (int) $this->option('company');

        if (!is_file($file)) {
            $this->error("File not found: {$file}");
            return self::FAILURE;
        }
        if (!$company || !\App\Models\User::whereKey($company)->exists()) {
            $this->error('Pass --company=<id of the company user>.');
            return self::FAILURE;
        }

        $result = $importer->import($file, $company, $company, (bool) $this->option('dry-run'));

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        if ($result['errors']) {
            $this->error('Nothing was imported. Fix the problems above and run it again.');
            return self::FAILURE;
        }

        $this->info(($this->option('dry-run') ? '[dry run] ' : '')
            . "Items: {$result['items_created']} new, {$result['items_updated']} updated. "
            . "Recipes: {$result['recipes']} ({$result['recipe_lines']} ingredient lines).");

        return self::SUCCESS;
    }
}
