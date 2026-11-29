<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Workdo\ProductService\Models\RecipeItem;
use Workdo\ProductService\Models\WarehouseStock;

class BomOpeningStock extends Command
{
    protected $signature = 'bom:opening-stock {--company= : ID of the company (tenant) user}
                            {--warehouse= : ID of the warehouse to stock}
                            {--kg=20 : Opening quantity of each raw material stocked in kg}
                            {--litre=40 : Opening quantity of each raw material stocked in litres}
                            {--units=1000 : Opening quantity of each raw material counted in units}';

    protected $description = 'Set an opening stock of every raw material used in a recipe (for demos and testing)';

    public function handle(): int
    {
        $company = (int) $this->option('company');
        $warehouse = (int) $this->option('warehouse');

        if (!$company || !$warehouse
            || !\App\Models\Warehouse::where('created_by', $company)->whereKey($warehouse)->exists()) {
            $this->error('Pass --company=<company user id> and --warehouse=<id of one of its warehouses>.');
            return self::FAILURE;
        }

        $ingredients = RecipeItem::with('ingredient.unitRelation')
            ->whereHas('recipe', fn ($q) => $q->where('created_by', $company))
            ->get()->pluck('ingredient')->unique('id');

        foreach ($ingredients as $ingredient) {
            $unit = strtolower((string) $ingredient->unitRelation?->unit_name);
            $quantity = match (true) {
                $unit === 'kg' => (float) $this->option('kg'),
                in_array($unit, ['ltr', 'l', 'litre'], true) => (float) $this->option('litre'),
                default => (float) $this->option('units'),
            };

            WarehouseStock::updateOrCreate(
                ['product_id' => $ingredient->id, 'warehouse_id' => $warehouse],
                ['quantity' => $quantity]
            );
        }

        $this->info("Opening stock set for {$ingredients->count()} raw materials.");
        return self::SUCCESS;
    }
}
