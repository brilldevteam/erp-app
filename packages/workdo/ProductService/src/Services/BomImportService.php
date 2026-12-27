<?php

namespace Workdo\ProductService\Services;

use App\Services\Audit\AuditTrail;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;

/**
 * Imports the product master, menu items and Bill of Materials from the client's Odoo-style workbook.
 *
 * Sheets: "Product Master" (name, default_code, list_price, standard_price, pos_categ_ids, categ_id, uom_id),
 * "Menu Items" (name, default_code, Selling Price ...) and "Bill of Materials (Recipe)"
 * (a "Product/Name" row starts a recipe, the rows below it hold the components).
 */
class BomImportService
{
    // The unit name the ERP stores for each unit used in the workbook.
    private const UNIT_NAMES = ['units' => 'pcs', 'kg' => 'kg', 'l' => 'ltr'];

    private array $colors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6', '#14b8a6', '#f97316', '#6366f1'];

    /**
     * @return array{items_created:int, items_updated:int, recipes:int, recipe_lines:int, errors:array<int,string>, warnings:array<int,string>}
     */
    public function import(string $path, int $tenantId, int $userId, bool $dryRun = false): array
    {
        $book = IOFactory::load($path);

        $master = $this->rows($book->getSheetByName('Product Master'));
        $menu = $this->rows($book->getSheetByName('Menu Items'));
        $bom = $book->getSheetByName('Bill of Materials (Recipe)');

        $result = ['items_created' => 0, 'items_updated' => 0, 'recipes' => 0, 'recipe_lines' => 0, 'errors' => [], 'warnings' => []];

        if (!$master) {
            $result['errors'][] = __('The "Product Master" sheet is missing or empty.');
            return $result;
        }

        $recipes = $bom ? $this->parseRecipes($this->rawRows($bom)) : [];
        $menuPrices = [];
        foreach ($menu as $row) {
            $menuPrices[$this->key($row['name'] ?? '')] = (float) ($row['selling price'] ?? 0);
        }

        $masterKeys = [];
        foreach ($master as $row) {
            $masterKeys[$this->key($row['name'] ?? '')] = true;
        }
        foreach ($recipes as $menuName => $recipe) {
            foreach ($recipe['lines'] as $line) {
                if (!isset($masterKeys[$this->key($line['component'])])) {
                    $result['errors'][] = __('Recipe ":menu": ingredient ":item" is not in the Product Master.', ['menu' => $menuName, 'item' => $line['component']]);
                }
                if (!UnitConverter::known($line['unit'])) {
                    $result['errors'][] = __('Recipe ":menu": unknown unit ":unit" for ":item".', ['menu' => $menuName, 'unit' => $line['unit'], 'item' => $line['component']]);
                }
            }
            if (!isset($masterKeys[$this->key($menuName)])) {
                $result['errors'][] = __('Recipe ":menu" is not in the Product Master.', ['menu' => $menuName]);
            }
        }

        if ($result['errors'] || $dryRun) {
            $result['items_created'] = count($master);
            $result['recipes'] = count($recipes);
            $result['recipe_lines'] = array_sum(array_map(fn ($r) => count($r['lines']), $recipes));
            return $result;
        }

        $audit = app(AuditTrail::class);
        $audit->withSource('import', function () use ($audit, $master, $menuPrices, $recipes, $tenantId, $userId, &$result) {
            DB::transaction(function () use ($audit, $master, $menuPrices, $recipes, $tenantId, $userId, &$result) {
                $units = [];
                $categories = [];
                $itemsByKey = [];

                foreach ($master as $row) {
                    $name = trim((string) $row['name']);
                    if ($name === '') {
                        continue;
                    }

                    $unitId = $this->unitId($units, (string) ($row['uom_id'] ?? ''), $tenantId, $userId);
                    $categoryId = $this->categoryId($categories, (string) ($row['categ_id'] ?? ''), $tenantId, $userId);
                    $sku = trim((string) ($row['default_code'] ?? '')) ?: null;
                    $price = (float) ($row['list_price'] ?? 0);
                    if ($price <= 0) {
                        $price = $menuPrices[$this->key($name)] ?? 0;
                    }

                    $item = ProductServiceItem::where('created_by', $tenantId)
                        ->where(fn ($q) => $sku ? $q->where('sku', $sku)->orWhere('name', $name) : $q->where('name', $name))
                        ->first();
                    $isNew = !$item;
                    $item ??= new ProductServiceItem(['creator_id' => $userId, 'created_by' => $tenantId]);

                    $item->fill([
                        'name' => $name,
                        'sku' => $sku,
                        'category_id' => $categoryId,
                        'sale_price' => $price,
                        'purchase_price' => round((float) ($row['standard_price'] ?? 0), 4),
                        'unit' => $unitId,
                        'type' => 'product',
                        'is_active' => true,
                    ]);
                    $isNew ? $audit->created(fn () => tap($item)->save()) : $audit->record($item, 'changed', fn () => $item->save());

                    $itemsByKey[$this->key($name)] = $item;
                    $isNew ? $result['items_created']++ : $result['items_updated']++;
                }

                foreach ($recipes as $menuName => $data) {
                    $menuItem = $itemsByKey[$this->key($menuName)];

                    $recipe = Recipe::firstOrNew(['product_id' => $menuItem->id, 'created_by' => $tenantId]);
                    $save = function () use ($recipe, $data, $userId, $itemsByKey, &$result) {
                        $recipe->fill(['yield_quantity' => $data['yield'] ?: 1, 'is_active' => true, 'creator_id' => $userId])->save();
                        $recipe->items()->delete();

                        foreach ($data['lines'] as $line) {
                            $recipe->items()->create([
                                'ingredient_id' => $itemsByKey[$this->key($line['component'])]->id,
                                'quantity' => $line['quantity'],
                                'unit' => $line['unit'],
                            ]);
                            $result['recipe_lines']++;
                        }

                        return $recipe;
                    };
                    $recipe->exists ? $audit->record($recipe, 'changed', $save) : $audit->created($save);
                    $result['recipes']++;
                }
            });
        });

        return $result;
    }

    private function unitId(array &$cache, string $excelUnit, int $tenantId, int $userId): ?int
    {
        $name = self::UNIT_NAMES[strtolower(trim($excelUnit))] ?? (trim($excelUnit) ?: 'pcs');

        return $cache[$name] ??= (ProductServiceUnit::where('unit_name', $name)->where('created_by', $tenantId)->first()
            ?? app(AuditTrail::class)->created(fn () => ProductServiceUnit::create(['unit_name' => $name, 'created_by' => $tenantId, 'creator_id' => $userId])))->id;
    }

    private function categoryId(array &$cache, string $category, int $tenantId, int $userId): ?int
    {
        $category = trim($category);
        if ($category === '') {
            return null;
        }

        return $cache[$category] ??= (ProductServiceCategory::where('name', $category)->where('created_by', $tenantId)->first()
            ?? app(AuditTrail::class)->created(fn () => ProductServiceCategory::create(['name' => $category, 'created_by' => $tenantId,
                'color' => $this->colors[count($cache) % count($this->colors)], 'creator_id' => $userId])))->id;
    }

    /** Parses the BoM sheet: a row with "Product/Name" starts a recipe, the rows after it are its components. */
    private function parseRecipes(array $rows): array
    {
        $recipes = [];
        $current = null;

        foreach (array_slice($rows, 1) as $row) {
            $product = trim((string) ($row[1] ?? ''));
            $component = trim((string) ($row[4] ?? ''));

            if ($product !== '') {
                $current = $product;
                $recipes[$current] = ['yield' => (float) ($row[3] ?? 1), 'lines' => []];
            }

            if ($component !== '' && $current !== null) {
                $recipes[$current]['lines'][] = [
                    'component' => $component,
                    'unit' => trim((string) ($row[5] ?? '')),
                    'quantity' => (float) ($row[6] ?? 0),
                ];
            }
        }

        return $recipes;
    }

    /** @return array<int, array<string, mixed>> rows keyed by lower-case header */
    private function rows($sheet): array
    {
        if (!$sheet) {
            return [];
        }

        $raw = $this->rawRows($sheet);
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), array_shift($raw) ?? []);
        $rows = [];
        foreach ($raw as $row) {
            if (trim((string) ($row[0] ?? '')) === '') {
                continue;
            }
            $rows[] = array_combine($header, array_slice(array_pad($row, count($header), null), 0, count($header)));
        }

        return $rows;
    }

    private function rawRows($sheet): array
    {
        return $sheet->toArray(null, true, false, false);
    }

    private function key(string $name): string
    {
        return strtolower(trim(preg_replace('/\s+/', ' ', $name)));
    }
}
