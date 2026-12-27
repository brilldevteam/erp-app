<?php

namespace App\Services\BulkImport\Definitions;

use App\Models\Warehouse;
use App\Services\BulkImport\Concerns\NormalizesImportValues;
use App\Services\BulkImport\MasterRecordDefinition;
use Illuminate\Http\Request;
use Workdo\ProductService\Events\CreateProductServiceItem;
use Workdo\ProductService\Events\UpdateProductServiceItem;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\ProductService\Services\UnitConverter;

class ProductServiceDefinition implements MasterRecordDefinition
{
    use NormalizesImportValues;

    public function key(): string { return 'product-service-items'; }
    public function permission(): string { return 'import-product-service-items'; }
    public function createPermission(): string { return 'create-product-service-item'; }

    public function headers(): array
    {
        return [
            'name', 'sku', 'type', 'category', 'unit', 'taxes', 'sale_price',
            'purchase_price', 'description', 'long_description', 'warehouse', 'quantity',
        ];
    }

    public function requiredFields(): array
    {
        return ['name', 'sku'];
    }

    public function aliases(): array
    {
        return [
            'name' => ['item name', 'product name', 'service name'],
            'sku' => ['item sku', 'item code', 'product code', 'code', 'default_code', 'internal reference'],
            'type' => ['item type', 'product type'],
            'category' => ['category name', 'categ_id', 'product category'],
            'unit' => ['unit name', 'unit of measurement', 'uom', 'uom_id', 'unit of measure'],
            'taxes' => ['tax', 'tax name'],
            'sale_price' => ['selling price', 'sales price', 'rate', 'price', 'list_price'],
            'purchase_price' => ['cost price', 'purchase rate', 'cost', 'standard_price'],
            'description' => ['short description'],
            'long_description' => ['detailed description'],
            'warehouse' => ['warehouse name'],
            'quantity' => ['opening stock', 'opening quantity', 'stock', 'initial stock', 'on hand quantity', 'quantity on hand', 'qty_available'],
        ];
    }

    public function example(): array
    {
        return [
            'Example Product', 'SKU-100', 'product', 'General', 'Piece', 'VAT 15%',
            '100', '70', 'Short description', 'Long description', 'Main Warehouse', '25',
        ];
    }

    public function instructions(): array
    {
        return [
            'type accepts product, service, or part.',
            'category, unit, taxes, and warehouse are optional; supplied names must match existing setup.',
            'Separate multiple tax names with commas, semicolons, or pipes.',
            'warehouse and quantity are optional; quantity may have decimals (for example 2.5 for kg or litres); service stock values are ignored.',
            'A unit written differently but meaning the same (L for ltr, Units for pcs) is matched to your unit.',
            'SKU is the duplicate key and is matched without case sensitivity.',
            'Services may leave SKU empty; a service without SKU is matched by its name.',
        ];
    }

    public function prepare(array $row): array
    {
        $row['type'] = strtolower($this->text($row['type'] ?? '')) ?: 'product';
        $row['sale_price'] = $this->nullableText($row['sale_price'] ?? null) ?? 0;
        $row['purchase_price'] = $this->nullableText($row['purchase_price'] ?? null) ?? 0;

        return $row;
    }

    public function identity(array $row): string
    {
        $sku = strtolower($this->text($row['sku'] ?? ''));
        if ($sku !== '' || !$this->isService($row)) {
            return $sku;
        }

        $name = mb_strtolower($this->text($row['name'] ?? ''));

        return $name === '' ? '' : 'service:'.$name;
    }

    public function validate(array $row, int $tenantId): array
    {
        $errors = [];
        foreach ($this->requiredFields() as $field) {
            // Services carry no SKU, like the ERP service form.
            if ($field === 'sku' && $this->isService($row)) {
                continue;
            }
            if ($this->text($row[$field] ?? '') === '') {
                $errors[] = ucfirst(str_replace('_', ' ', $field)).' is required.';
            }
        }

        $type = strtolower($this->text($row['type'] ?? ''));
        if (!in_array($type, ['product', 'service', 'part'], true)) {
            $errors[] = 'Type must be product, service, or part.';
        }

        foreach (['sale_price', 'purchase_price'] as $field) {
            if (!is_numeric($row[$field] ?? null) || (float) $row[$field] < 0) {
                $errors[] = ucfirst(str_replace('_', ' ', $field)).' must be zero or greater.';
            }
        }

        if ($this->nullableText($row['category'] ?? null) && !$this->category($row, $tenantId)) {
            $errors[] = 'Category was not found for this company.';
        }
        if ($this->nullableText($row['unit'] ?? null) && !$this->unit($row, $tenantId)) {
            $errors[] = 'Unit was not found for this company.';
        }
        foreach ($this->split($row['taxes'] ?? '') as $tax) {
            if (!ProductServiceTax::where('created_by', $tenantId)
                ->whereRaw('LOWER(tax_name) = ?', [strtolower($tax)])->exists()) {
                $errors[] = "Tax '{$tax}' was not found for this company.";
            }
        }

        if (($warehouse = $this->nullableText($row['warehouse'] ?? null))
            && !Warehouse::where('created_by', $tenantId)
                ->whereRaw('LOWER(name) = ?', [strtolower($warehouse)])->exists()) {
            $errors[] = 'Warehouse was not found for this company.';
        }

        if ($type !== 'service' && $this->nullableText($row['quantity'] ?? null) !== null
            && (!is_numeric($row['quantity']) || (float) $row['quantity'] < 0)) {
            $errors[] = 'Quantity must be zero or a positive number.';
        }

        return array_values(array_unique($errors));
    }

    public function duplicate(array $row, int $tenantId): bool
    {
        return $this->existingRecord($row, $tenantId) !== null;
    }

    public function import(array $row, string $strategy, int $tenantId, int $actorId): string
    {
        $item = $this->existingRecord($row, $tenantId);
        $existingItem = (bool) $item;

        if ($item && $strategy === 'skip') {
            return 'skipped';
        }

        $category = $this->category($row, $tenantId);
        $unit = $this->unit($row, $tenantId);
        $taxNames = array_map('strtolower', $this->split($row['taxes'] ?? ''));
        $taxIds = ProductServiceTax::where('created_by', $tenantId)
            ->get()
            ->filter(fn ($tax) => in_array(strtolower($tax->tax_name), $taxNames, true))
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $values = [
            'name' => $this->text($row['name']),
            'sku' => $this->nullableText($row['sku'] ?? null),
            'type' => strtolower($this->text($row['type'])),
            'category_id' => $category?->id,
            'unit' => $unit ? (string) $unit->id : null,
            'tax_ids' => $taxIds,
            'sale_price' => (float) $row['sale_price'],
            'purchase_price' => (float) $row['purchase_price'],
            'description' => $this->nullableText($row['description'] ?? null),
            'long_description' => $this->nullableText($row['long_description'] ?? null),
        ];
        $request = new Request($values);

        if ($item) {
            $fieldMap = [
                'name' => 'name',
                'sku' => 'sku',
                'type' => 'type',
                'category' => 'category_id',
                'unit' => 'unit',
                'taxes' => 'tax_ids',
                'sale_price' => 'sale_price',
                'purchase_price' => 'purchase_price',
                'description' => 'description',
                'long_description' => 'long_description',
            ];
            $mapped = $row['_mapped_fields'] ?? [];
            $updateKeys = array_values(array_filter(
                $fieldMap,
                fn ($value, $field) => in_array($field, $mapped, true),
                ARRAY_FILTER_USE_BOTH
            ));
            $updateValues = array_intersect_key($values, array_flip($updateKeys));
            $item->update($updateValues);
            UpdateProductServiceItem::dispatch(new Request($updateValues), $item);
            $result = 'updated';
        } else {
            $item = ProductServiceItem::create($values + [
                'creator_id' => $actorId,
                'created_by' => $tenantId,
            ]);
            CreateProductServiceItem::dispatch($request, $item);
            $result = 'imported';
        }

        if ($values['type'] !== 'service'
            && (!$existingItem || $this->isMapped($row, 'quantity'))
            && ($warehouseName = $this->nullableText($row['warehouse'] ?? null))) {
            $warehouse = Warehouse::where('created_by', $tenantId)
                ->whereRaw('LOWER(name) = ?', [strtolower($warehouseName)])
                ->firstOrFail();
            // Opening stock keeps its decimals and is recorded as a stock movement, like any other stock change.
            $quantity = round((float) ($row['quantity'] ?? 0), 4);
            $stock = WarehouseStock::where('product_id', $item->id)->where('warehouse_id', $warehouse->id)->first();
            if (!$stock && $quantity == 0.0) {
                WarehouseStock::create(['product_id' => $item->id, 'warehouse_id' => $warehouse->id, 'quantity' => 0]);
            } elseif (!$stock || abs((float) $stock->quantity - $quantity) > 0.00005) {
                app(StockAdjustmentService::class)->adjust($item, $warehouse->id, 'set', $quantity, 'Opening stock (import)');
            }
        }

        return $result;
    }

    /**
     * Items are matched by SKU. A service without SKU is matched by name among the company's services without SKU.
     */
    public function existingRecord(array $row, int $tenantId): ?ProductServiceItem
    {
        $sku = strtolower($this->text($row['sku'] ?? ''));
        $query = ProductServiceItem::where('created_by', $tenantId);
        if ($sku !== '') {
            return $query->whereRaw('LOWER(sku) = ?', [$sku])->first();
        }

        $name = mb_strtolower($this->text($row['name'] ?? ''));
        if (!$this->isService($row) || $name === '') {
            return null;
        }

        return $query->where('type', 'service')
            ->where(fn ($items) => $items->whereNull('sku')->orWhere('sku', ''))
            ->whereRaw('LOWER(name) = ?', [$name])
            ->first();
    }

    private function isService(array $row): bool
    {
        return strtolower($this->text($row['type'] ?? '')) === 'service';
    }

    private function isMapped(array $row, string $field): bool
    {
        return in_array($field, $row['_mapped_fields'] ?? [], true);
    }

    private function category(array $row, int $tenantId): ?ProductServiceCategory
    {
        return ProductServiceCategory::where('created_by', $tenantId)
            ->whereRaw('LOWER(name) = ?', [strtolower($this->text($row['category'] ?? ''))])
            ->first();
    }

    private function unit(array $row, int $tenantId): ?ProductServiceUnit
    {
        $name = strtolower($this->text($row['unit'] ?? ''));
        $exact = ProductServiceUnit::where('created_by', $tenantId)->whereRaw('LOWER(unit_name) = ?', [$name])->first();
        if ($exact || $name === '' || !UnitConverter::known($name)) {
            return $exact;
        }

        // The same unit written differently (L / ltr / litre, Units / pcs). Different sizes never match: g is not kg.
        foreach (ProductServiceUnit::where('created_by', $tenantId)->get() as $unit) {
            if (UnitConverter::known($unit->unit_name)) {
                try {
                    if (abs(UnitConverter::factor($name, $unit->unit_name) - 1) < 1e-9) {
                        return $unit;
                    }
                } catch (\InvalidArgumentException) {
                    // a different kind of unit
                }
            }
        }

        return null;
    }
}
