<?php

namespace Tests\Smoke;

use App\Models\Warehouse;
use App\Services\SalesLineAmounts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;
use Workdo\Assets\Models\Asset;
use Workdo\Assets\Models\AssetDepreciation;
use Workdo\Assets\Models\AssetDisposal;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceTax;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\BomImportService;

/** Products, recipes, warehouses, stock by hand, assets and billing counters leave an audit record for every change. */
class AuditProductsStockTest extends TestCase
{
    use AuditAssertions, DatabaseTransactions;

    private const COMPANY = 4;

    private Warehouse $warehouse;

    private int $category;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signInAsCompany();
        $this->warehouse = $this->make(Warehouse::class, ['name' => 'Audit Store', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true]);
        $this->category = $this->make(ProductServiceCategory::class, ['name' => 'Audit Category', 'color' => '#000000'])->id;
        $this->unit = $this->make(ProductServiceUnit::class, ['unit_name' => 'kg'])->id;
    }

    private function product(array $values = []): ProductServiceItem
    {
        return $this->make(ProductServiceItem::class, $values + ['name' => 'Audit '.uniqid(), 'sku' => uniqid('AU'), 'sale_price' => 10, 'purchase_price' => 4,
            'type' => 'product', 'unit' => $this->unit, 'category_id' => $this->category]);
    }

    /** Create, save again without a change, change and delete one record through its screen. */
    private function lifecycle(string $type, string $class, string $route, array $values, array $change): void
    {
        $this->ok($this->post(route("{$route}.store"), $values));
        $this->assertSame(["{$type} created"], $this->recorded(), $type);
        $record = $class::findOrFail($this->last($type)->document_id);

        $this->ok($this->put(route("{$route}.update", $record), $values));
        $this->assertSame([], $this->recorded(), "{$type}: saving without a change");

        $this->ok($this->put(route("{$route}.update", $record), $change + $values));
        $this->assertSame(["{$type} changed"], $this->recorded(), $type);
        foreach ($change as $field => $value) {
            $this->assertEquals([$values[$field], $value], [$this->last($type)->old_values[$field], $this->last($type)->new_values[$field]], "{$type} {$field}");
        }

        $this->ok($this->delete(route("{$route}.destroy", $record)));
        $this->assertSame(["{$type} deleted"], $this->recorded(), $type);
        $this->assertNull($class::find($record->id));
    }

    public function test_tax_unit_category_warehouse_and_billing_counter(): void
    {
        $this->lifecycle('tax', ProductServiceTax::class, 'product-service.taxes', ['tax_name' => 'Audit', 'rate' => 5], ['rate' => 7]);
        $this->lifecycle('product_unit', ProductServiceUnit::class, 'product-service.units', ['unit_name' => 'Audit'], ['unit_name' => 'Audit 2']);
        $this->lifecycle('product_category', ProductServiceCategory::class, 'product-service.item-categories', ['name' => 'Audit', 'color' => '#111111'], ['name' => 'Audit 2']);
        $this->lifecycle('warehouse', Warehouse::class, 'warehouses', ['name' => 'Audit', 'address' => 'Street', 'city' => 'Doha', 'zip_code' => '1', 'phone' => null,
            'email' => null, 'is_active' => true], ['city' => 'Wakra', 'is_active' => false]);

        // The bank account of a counter is saved by a listener and is in the same record.
        $banks = DB::table('bank_accounts')->where('created_by', self::COMPANY)->orderBy('id')->limit(2)->pluck('id');
        $this->lifecycle('billing_counter', PosBillingCounter::class, 'pos.billing-counters', ['name' => 'Audit', 'code' => 'AUD-1', 'status' => true, 'description' => null,
            'bank_account_id' => $banks[0]], ['bank_account_id' => $banks[1]]);
    }

    public function test_product_with_its_stock(): void
    {
        $tax = $this->make(ProductServiceTax::class, ['tax_name' => 'Audit VAT', 'rate' => 5])->id;
        $values = ['name' => 'Audit Milk', 'sku' => 'AUDIT-MILK', 'category_id' => $this->category, 'tax_ids' => [$tax], 'sale_price' => 10, 'purchase_price' => 4, 'unit' => $this->unit,
            'quantity' => 5, 'warehouse_id' => $this->warehouse->id, 'type' => 'product', 'description' => null];
        $this->ok($this->post(route('product-service.items.store'), $values));
        $this->assertSame(['product created', 'stock_adjustment created'], $this->recorded());
        $log = $this->last('product');
        $this->assertEquals(['category_id' => [$this->category => 'Audit Category'], 'unit' => [$this->unit => 'kg'], 'tax_ids' => [$tax => 'Audit VAT']], $log->labels);
        $item = ProductServiceItem::findOrFail($log->document_id);

        $this->ok($this->put(route('product-service.items.update', $item), $values));
        $this->assertSame([], $this->recorded());
        $this->ok($this->put(route('product-service.items.update', $item), ['sale_price' => 12, 'quantity' => 3] + $values));
        $this->assertSame(['product changed', 'stock_adjustment created'], $this->recorded());
        $this->assertSame(['sale_price'], array_keys($this->last('product')->new_values));
        $this->assertEquals([-2, 'Stock count correction'], [$this->last('stock_adjustment')->new_values['quantity'], $this->last('stock_adjustment')->new_values['reason']]);

        $this->ok($this->post(route('product-service.stock.store'), ['product_id' => $item->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 4]));
        $this->ok($this->post(route('product-service.stock.adjust'), ['product_id' => $item->id, 'warehouse_id' => $this->warehouse->id, 'type' => 'decrease',
            'quantity' => 1, 'reason' => 'Wastage', 'notes' => 'Audit note']));
        $this->assertSame(['stock_adjustment created', 'stock_adjustment created'], $this->recorded());
        $this->assertSame(['Wastage', 'Audit note'], [$this->last('stock_adjustment')->new_values['reason'], $this->last('stock_adjustment')->new_values['notes']]);

        $this->make(Recipe::class, ['product_id' => $item->id, 'is_active' => true]);
        $this->ok($this->delete(route('product-service.items.destroy', $item)));
        $this->assertSame(['product deleted', 'product stock_deleted', 'recipe deleted'], $this->recorded());
        $this->assertSame(0, WarehouseStock::where('product_id', $item->id)->count());
        $lost = \App\Models\AuditLog::where('document_type', 'product')->where('action', 'stock_deleted')->latest('id')->first();
        $this->assertEquals([6, $this->warehouse->id], [$lost->new_values['stocks'][0]['quantity'], $lost->new_values['stocks'][0]['warehouse_id']]);
    }

    public function test_the_automatic_main_warehouse_is_recorded(): void
    {
        Warehouse::where('created_by', self::COMPANY)->update(['is_active' => false]);
        $this->ok($this->post(route('product-service.items.store'), ['name' => 'Audit Tea', 'sku' => 'AUDIT-TEA', 'category_id' => $this->category, 'sale_price' => 1,
            'purchase_price' => 1, 'unit' => $this->unit, 'quantity' => 0, 'type' => 'product']));
        $this->assertSame(['product created', 'warehouse created'], $this->recorded());
    }

    public function test_a_description_typed_on_a_sales_line_is_a_change_of_the_product(): void
    {
        $item = $this->product(['description' => 'Old']);
        $this->source = 'system';
        SalesLineAmounts::syncProductDescription($item->id, 'New text', self::COMPANY);
        $this->assertSame(['product changed'], $this->recorded());
        $this->assertSame(['New text', '<p>New text</p>'], [$item->fresh()->description, $item->fresh()->long_description]);
        SalesLineAmounts::syncProductDescription($item->id, 'New text', self::COMPANY);
        SalesLineAmounts::syncProductDescription($item->id, 'Other company', 664);
        $this->assertSame([], $this->recorded());
        $this->assertSame('New text', $item->fresh()->description);
    }

    public function test_recipe_and_the_costs_typed_on_it(): void
    {
        [$menu, $milk, $sugar] = [$this->product(), $this->product(), $this->product()];
        $save = fn (array $lines, array $costs = []) => $this->ok($this->put(route('product-service.recipes.update', $menu), ['is_active' => true, 'lines' => $lines, 'costs' => $costs]));
        $line = fn ($item, $quantity) => ['ingredient_id' => $item->id, 'quantity' => $quantity, 'unit' => 'kg', 'waste_percent' => 0];

        $save([$line($milk, 1)], [$milk->id => 6]);
        $this->assertSame(['product changed', 'recipe created'], $this->recorded());
        $this->assertSame([$milk->id => $milk->name], $this->last('recipe')->labels['ingredient_id']);
        $this->checkFailure = false; // the same lines are written again with new ids
        $save([$line($milk, 1)], [$milk->id => 6]);
        $this->checkFailure = true;
        $this->assertSame([], $this->recorded());
        $save([$line($milk, 2), $line($sugar, 1)]);
        $this->assertSame(['recipe changed'], $this->recorded());
        $this->assertCount(2, $this->last('recipe')->new_values['items']);
        $save([]);
        $this->assertSame(['recipe deleted'], $this->recorded());
        $this->assertCount(2, $this->last('recipe')->old_values['items']);
    }

    public function test_the_recipe_workbook(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setTitle('Product Master')->fromArray([['name', 'default_code', 'list_price', 'standard_price', 'pos_categ_ids', 'categ_id', 'uom_id'],
            ['Audit Latte', 'AUDIT-L', 18, 0, '', 'Audit Drinks', 'Units'], ['Audit Milk', 'AUDIT-M', 0, 4, '', 'Audit Drinks', 'audit-unit']]);
        $book->createSheet()->setTitle('Menu Items')->fromArray([['name', 'default_code', 'Selling Price'], ['Audit Latte', 'AUDIT-L', 18]]);
        $book->createSheet()->setTitle('Bill of Materials (Recipe)')->fromArray([['', 'Product/Name', '', 'Quantity', 'Component', 'Unit', 'Quantity'],
            ['', 'Audit Latte', '', 1, 'Audit Milk', 'kg', 0.2]]);
        $path = tempnam(sys_get_temp_dir(), 'bom').'.xlsx';
        (new Xlsx($book))->save($path);
        $this->source = 'import';
        try {
            $result = app(BomImportService::class)->import($path, self::COMPANY, self::COMPANY);
            $this->assertSame([2, 1, []], [$result['items_created'], $result['recipes'], $result['errors']]);
            $first = array_count_values($this->recorded());
            $this->assertSame([2, 1, 1], [$first['product created'], $first['recipe created'], $first['product_category created']]);
            $this->assertGreaterThanOrEqual(1, $first['product_unit created']);

            app(BomImportService::class)->import($path, self::COMPANY, self::COMPANY);
            $this->assertSame([], $this->recorded());
        } finally {
            unlink($path);
        }
    }

    /** The database would delete the sales and transfers together with the warehouse or the item. */
    public function test_a_used_warehouse_or_item_cannot_be_deleted(): void
    {
        $item = $this->product();
        $other = $this->make(Warehouse::class, ['name' => 'Audit Store 2', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true]);
        $this->make(\App\Models\Transfer::class, ['from_warehouse' => $this->warehouse->id, 'to_warehouse' => $other->id, 'product_id' => $item->id, 'quantity' => 1, 'date' => now()]);
        $sold = $this->product();
        $sale = $this->make(\Workdo\Pos\Models\Pos::class, ['sale_number' => 'AUDIT-POS', 'warehouse_id' => $other->id, 'pos_date' => now(), 'status' => 'completed']);
        DB::table('pos_items')->insert(['pos_id' => $sale->id, 'product_id' => $sold->id, 'quantity' => 1, 'price' => 1, 'subtotal' => 1, 'total_amount' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $ingredient = $this->product();
        $this->make(Recipe::class, ['product_id' => $sold->id])->items()->create(['ingredient_id' => $ingredient->id, 'quantity' => 1, 'unit' => 'kg']);

        foreach ([['warehouses.destroy', $this->warehouse, 'stock transfers'], ['warehouses.destroy', $other, 'POS sales, stock transfers'],
            ['product-service.items.destroy', $item, 'stock transfers'], ['product-service.items.destroy', $sold, 'POS sales'],
            ['product-service.items.destroy', $ingredient, 'recipes']] as [$route, $record, $reason]) {
            $this->delete(route($route, $record))->assertSessionHas('error', fn ($message) => str_contains($message, $reason));
            $this->forgetMessages();
            $this->assertNotNull($record->fresh());
        }
        $this->assertSame([], $this->recorded());
    }

    public function test_a_deleted_warehouse_says_how_much_stock_it_had(): void
    {
        WarehouseStock::create(['product_id' => $this->product()->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 9]);
        $this->ok($this->delete(route('warehouses.destroy', $this->warehouse)));
        $this->assertSame(['warehouse deleted', 'warehouse stock_deleted'], $this->recorded());
    }

    public function test_asset_and_its_depreciation(): void
    {
        $category = DB::table('assets_categories')->insertGetId(['name' => 'Audit', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $values = ['name' => 'Audit Van', 'purchase_date' => '2026-01-01', 'supported_date' => null, 'serial_code' => 'AUD-1', 'quantity' => 1, 'unit_price' => 1000,
            'purchase_cost' => 1000, 'warranty_period' => null, 'description' => null, 'image' => null, 'location_id' => null, 'category_id' => $category];
        $this->lifecycle('asset', Asset::class, 'assets.assets', $values, ['purchase_cost' => 900]);

        $this->ok($this->post(route('assets.assets.store'), $values));
        $asset = $this->last('asset')->document_id;
        $this->mark();
        $this->lifecycle('asset_depreciation', AssetDepreciation::class, 'assets.asset-depreciation', ['asset_id' => $asset, 'depreciation_method' => 'straight_line',
            'useful_life_years' => 5, 'salvage_value' => 0, 'depreciation_start_date' => '2026-01-01', 'notes' => null], ['useful_life_years' => 4]);

        // The database deletes the parts of an asset; each still gets its record.
        $this->make(AssetDepreciation::class, ['asset_id' => $asset, 'depreciation_method' => 'straight_line', 'useful_life_years' => 5, 'salvage_value' => 0,
            'annual_depreciation' => 200, 'depreciation_start_date' => '2026-01-01']);
        $this->make(AssetDisposal::class, ['asset_id' => $asset, 'disposal_date' => '2026-02-01', 'disposal_type' => 'scrapped', 'reason' => 'Audit', 'voided_at' => now(), 'voided_by' => self::COMPANY]);
        $this->ok($this->delete(route('assets.assets.destroy', $asset)));
        $this->assertSame(['asset deleted', 'asset_depreciation deleted', 'asset_disposal deleted'], $this->recorded());
    }
}
