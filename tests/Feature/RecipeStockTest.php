<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosItem;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;
use Workdo\ProductService\Services\BomImportService;
use Workdo\ProductService\Services\RecipeStockService;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\ProductService\Services\UnitConverter;

/**
 * Recipes (Bill of Materials), automatic raw material deduction, stock adjustments and the workbook import.
 * Everything is rolled back after each test.
 */
class RecipeStockTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Warehouse $warehouse;
    private ProductServiceItem $beans;
    private ProductServiceItem $milk;
    private ProductServiceItem $cup;
    private ProductServiceItem $latte;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = User::factory()->create(['type' => 'company', 'created_by' => null]);
        Auth::login($this->company);

        $this->warehouse = Warehouse::create([
            'name' => 'Cafe', 'address' => 'Street', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true,
            'creator_id' => $this->company->id, 'created_by' => $this->company->id,
        ]);

        // Raw materials are stocked in kg, litres and pieces; the recipe uses g, ml and units.
        $this->beans = $this->item('Coffee Beans', 'kg', purchase: 60);
        $this->milk = $this->item('Milk', 'ltr', purchase: 8);
        $this->cup = $this->item('Cup', 'pcs', purchase: 0.5);
        $this->latte = $this->item('Latte', 'pcs', sale: 18);

        $this->stock($this->beans, 2);      // 2 kg
        $this->stock($this->milk, 1);       // 1 L
        $this->stock($this->cup, 100);

        $recipe = Recipe::create(['product_id' => $this->latte->id, 'yield_quantity' => 1, 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);
        $recipe->items()->create(['ingredient_id' => $this->beans->id, 'quantity' => 22, 'unit' => 'g']);
        $recipe->items()->create(['ingredient_id' => $this->milk->id, 'quantity' => 200, 'unit' => 'ml']);
        $recipe->items()->create(['ingredient_id' => $this->cup->id, 'quantity' => 1, 'unit' => 'Units']);
    }

    // ---- units -------------------------------------------------------------------------------------------------

    public function test_units_convert_between_recipe_and_stock_units(): void
    {
        $this->assertEqualsWithDelta(0.001, UnitConverter::factor('g', 'kg'), 1e-9);
        $this->assertEqualsWithDelta(0.001, UnitConverter::factor('ml', 'ltr'), 1e-9);
        $this->assertEqualsWithDelta(1000.0, UnitConverter::factor('kg', 'g'), 1e-9);
        $this->assertSame(1.0, UnitConverter::factor('Units', 'pcs'));
        $this->assertSame(1.0, UnitConverter::factor('g', null), 'No stock unit means the quantity is used as it is.');
    }

    public function test_units_of_different_kinds_cannot_be_converted(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        UnitConverter::factor('g', 'ltr');
    }

    // ---- costing -----------------------------------------------------------------------------------------------

    public function test_recipe_cost_uses_the_stock_unit_price_and_converts_units(): void
    {
        // 0.022 kg x 60 + 0.2 L x 8 + 1 x 0.5 = 1.32 + 1.6 + 0.5
        $recipe = app(RecipeStockService::class)->recipeFor($this->latte->id);

        $this->assertEqualsWithDelta(3.42, app(RecipeStockService::class)->costPerPortion($recipe), 0.0001);
    }

    public function test_waste_percent_raises_the_quantity_used(): void
    {
        $recipe = Recipe::where('product_id', $this->latte->id)->first();
        $recipe->items()->where('ingredient_id', $this->beans->id)->update(['waste_percent' => 10]);

        $lines = collect(app(RecipeStockService::class)->requirements($recipe->fresh('items.ingredient.unitRelation'), 1));

        $this->assertEqualsWithDelta(0.0242, $lines->firstWhere(fn ($l) => $l['ingredient']->id === $this->beans->id)['quantity'], 1e-9);
    }

    public function test_available_portions_is_limited_by_the_scarcest_ingredient(): void
    {
        $recipe = app(RecipeStockService::class)->recipeFor($this->latte->id);

        // milk: 1 L / 0.2 L = 5 portions; beans would allow 90, cups 100
        $this->assertSame(5, app(RecipeStockService::class)->availablePortions($recipe, $this->warehouse->id));
    }

    // ---- automatic deduction ---------------------------------------------------------------------------------

    public function test_selling_a_menu_item_takes_its_raw_materials_out_of_stock(): void
    {
        $sale = $this->sale($this->latte, 3);

        $handled = app(RecipeStockService::class)->consumeForPosSale($sale);

        $this->assertSame([$this->latte->id], $handled);
        $this->assertEqualsWithDelta(2 - 0.066, $this->onHand($this->beans), 1e-6);   // 3 x 22 g
        $this->assertEqualsWithDelta(1 - 0.6, $this->onHand($this->milk), 1e-6);      // 3 x 200 ml
        $this->assertEqualsWithDelta(97, $this->onHand($this->cup), 1e-6);
        $this->assertSame(0.0, $this->onHand($this->latte), 'The menu item itself has no stock to take from.');
    }

    public function test_every_deduction_is_recorded_as_a_movement_with_its_cost(): void
    {
        $sale = $this->sale($this->latte, 2);
        app(RecipeStockService::class)->consumeForPosSale($sale);

        $movements = StockMovement::where('reference_id', $sale->id)->where('movement_type', 'pos_sale')->get();

        $this->assertCount(3, $movements);
        $this->assertEqualsWithDelta(-0.044, (float) $movements->firstWhere('product_id', $this->beans->id)->quantity, 1e-9);
        $this->assertEqualsWithDelta(2 * 3.42, $movements->sum('total_cost'), 0.0001);
        $this->assertSame($this->latte->id, $movements->first()->source_product_id);
    }

    public function test_a_sale_is_blocked_and_nothing_changes_when_an_ingredient_would_run_out(): void
    {
        $sale = $this->sale($this->latte, 6); // needs 1.2 L of milk, only 1 L in stock

        try {
            app(RecipeStockService::class)->consumeForPosSale($sale);
            $this->fail('The sale should have been blocked.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Milk', $e->getMessage());
        }
    }

    public function test_items_without_a_recipe_are_not_handled_by_the_recipe_service(): void
    {
        $water = $this->item('Water Bottle', 'pcs', sale: 2);
        $this->stock($water, 10);

        $this->assertSame([], app(RecipeStockService::class)->consumeForPosSale($this->sale($water, 1)));
    }

    public function test_restoring_a_sale_puts_every_raw_material_back(): void
    {
        $sale = $this->sale($this->latte, 3);
        app(RecipeStockService::class)->consumeForPosSale($sale);

        app(RecipeStockService::class)->restoreForPosSale($sale, 'cancelled');

        $this->assertEqualsWithDelta(2.0, $this->onHand($this->beans), 1e-6);
        $this->assertEqualsWithDelta(1.0, $this->onHand($this->milk), 1e-6);
        $this->assertEqualsWithDelta(100.0, $this->onHand($this->cup), 1e-6);
        $this->assertSame(3, StockMovement::where('reference_id', $sale->id)->where('movement_type', 'pos_void')->count());
    }

    public function test_cost_of_a_sale_uses_recipe_cost_or_purchase_price(): void
    {
        $water = $this->item('Water Bottle', 'pcs', sale: 2, purchase: 0.4);
        $sale = $this->sale($this->latte, 2);
        PosItem::create(['pos_id' => $sale->id, 'product_id' => $water->id, 'quantity' => 5, 'price' => 2, 'subtotal' => 10, 'tax_amount' => 0, 'total_amount' => 10, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);

        $this->assertEqualsWithDelta(2 * 3.42 + 5 * 0.4, app(RecipeStockService::class)->saleCost($sale->fresh('items.product')), 0.01);
    }

    // ---- stock adjustments ---------------------------------------------------------------------------------------

    public function test_decrease_increase_and_set_change_stock_and_leave_a_record(): void
    {
        $adjust = app(StockAdjustmentService::class);

        $adjust->adjust($this->beans, $this->warehouse->id, 'decrease', 0.5, 'Spillage');
        $this->assertEqualsWithDelta(1.5, $this->onHand($this->beans), 1e-6);

        $adjust->adjust($this->beans, $this->warehouse->id, 'increase', 1, 'Stock received');
        $this->assertEqualsWithDelta(2.5, $this->onHand($this->beans), 1e-6);

        $move = $adjust->adjust($this->beans, $this->warehouse->id, 'set', 2.2, 'Stock count correction');
        $this->assertEqualsWithDelta(2.2, $this->onHand($this->beans), 1e-6);
        $this->assertEqualsWithDelta(-0.3, (float) $move->quantity, 1e-6, 'A count records the difference.');
        $this->assertSame(3, StockMovement::where('product_id', $this->beans->id)->where('movement_type', 'adjustment')->count());
    }

    public function test_stock_cannot_be_adjusted_below_zero(): void
    {
        $this->expectException(RuntimeException::class);
        app(StockAdjustmentService::class)->adjust($this->beans, $this->warehouse->id, 'decrease', 5, 'Wastage');
    }

    public function test_a_failed_adjustment_changes_nothing(): void
    {
        try {
            app(StockAdjustmentService::class)->adjust($this->beans, $this->warehouse->id, 'decrease', 5, 'Wastage');
        } catch (RuntimeException) {
        }

        $this->assertEqualsWithDelta(2.0, $this->onHand($this->beans), 1e-6);
        $this->assertSame(0, StockMovement::where('product_id', $this->beans->id)->count());
    }

    // ---- workbook import -----------------------------------------------------------------------------------------

    public function test_the_workbook_import_creates_items_and_recipes(): void
    {
        $path = $this->workbook(ingredientNameInRecipe: 'Arabica');

        $result = app(BomImportService::class)->import($path, $this->company->id, $this->company->id);

        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['recipes']);
        $this->assertSame(2, $result['recipe_lines']);

        $mocha = ProductServiceItem::where('created_by', $this->company->id)->where('sku', 'CHM-1')->first();
        $this->assertEquals(21, $mocha->sale_price);
        $recipe = Recipe::with('items.ingredient')->where('product_id', $mocha->id)->first();
        $this->assertEqualsCanonicalizing(['g', 'Units'], $recipe->items->pluck('unit')->all());
        $this->assertEquals(50.0, (float) $recipe->items->firstWhere('unit', 'g')->ingredient->purchase_price);
        @unlink($path);
    }

    public function test_the_import_changes_nothing_when_an_ingredient_is_missing_from_the_master(): void
    {
        $before = ProductServiceItem::where('created_by', $this->company->id)->count();
        $path = $this->workbook(ingredientNameInRecipe: 'Unknown Beans');

        $result = app(BomImportService::class)->import($path, $this->company->id, $this->company->id);

        $this->assertNotEmpty($result['errors']);
        $this->assertSame($before, ProductServiceItem::where('created_by', $this->company->id)->count());
        @unlink($path);
    }

    // ---- helpers -------------------------------------------------------------------------------------------------

    private function item(string $name, string $unit, float $sale = 0, float $purchase = 0): ProductServiceItem
    {
        $unitId = ProductServiceUnit::firstOrCreate(['unit_name' => $unit, 'created_by' => $this->company->id], ['creator_id' => $this->company->id])->id;

        return ProductServiceItem::create([
            'name' => $name, 'sku' => strtoupper(substr($name, 0, 3)) . '-' . uniqid(), 'sale_price' => $sale, 'purchase_price' => $purchase,
            'unit' => $unitId, 'type' => 'product', 'is_active' => true, 'creator_id' => $this->company->id, 'created_by' => $this->company->id,
        ]);
    }

    private function stock(ProductServiceItem $item, float $quantity): void
    {
        WarehouseStock::create(['product_id' => $item->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => $quantity]);
    }

    private function onHand(ProductServiceItem $item): float
    {
        return (float) WarehouseStock::where('product_id', $item->id)->where('warehouse_id', $this->warehouse->id)->value('quantity');
    }

    private function sale(ProductServiceItem $item, float $quantity): Pos
    {
        $sale = Pos::create([
            'sale_number' => 'T-' . uniqid(), 'warehouse_id' => $this->warehouse->id, 'pos_date' => now()->toDateString(),
            'creator_id' => $this->company->id, 'created_by' => $this->company->id,
        ]);
        PosItem::create(['pos_id' => $sale->id, 'product_id' => $item->id, 'quantity' => $quantity, 'price' => $item->sale_price, 'subtotal' => $quantity * $item->sale_price, 'tax_amount' => 0, 'total_amount' => $quantity * $item->sale_price, 'creator_id' => $this->company->id, 'created_by' => $this->company->id]);

        return $sale;
    }

    /** A small workbook in the client's format: one raw material, one packaging item and one menu item with a recipe. */
    private function workbook(string $ingredientNameInRecipe): string
    {
        $book = new Spreadsheet();
        $master = $book->getActiveSheet()->setTitle('Product Master');
        $master->fromArray([
            ['name', 'default_code', 'list_price', 'standard_price', 'pos_categ_ids', 'categ_id', 'uom_id'],
            ['Arabica', 'CHR-1', 0, 50, null, 'Goods / Coffee', 'kg'],
            ['Paper Cup', 'CHR-2', 0, 0.5, null, 'Expenses / Packaging', 'Units'],
            ['Mocha', 'CHM-1', 21, 0, 'Hot Drinks', 'Food / Manufactured', 'Units'],
        ]);
        $menu = $book->createSheet()->setTitle('Menu Items');
        $menu->fromArray([['name', 'default_code', 'Selling Price', 'pos_categ_ids', 'categ_id', 'uom_id'], ['Mocha', 'CHM-1', 21, 'Hot Drinks', 'Food / Manufactured', 'Units']]);
        $bom = $book->createSheet()->setTitle('Bill of Materials (Recipe)');
        $bom->fromArray([
            ['BoM Type', 'Product/Name', 'Unit', 'Quantity', 'BoM Lines/Component/Name', 'BoM Lines/Unit', 'BoM Lines/Quantity', 'Company'],
            ['Kit', 'Mocha', 'Units', 1, $ingredientNameInRecipe, 'g', 30, 'Cafe'],
            [null, null, null, null, 'Paper Cup', 'Units', 1, null],
        ]);

        $path = tempnam(sys_get_temp_dir(), 'bom') . '.xlsx';
        (new Xlsx($book))->save($path);

        return $path;
    }
}
