<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/** The server side of the Recipes, Stock and Stock Movements lists: search, tabs, sorting and summary numbers. */
class RecipeListPagesTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Warehouse $warehouse;
    private ProductServiceItem $withRecipe;
    private ProductServiceItem $withoutRecipe;
    private ProductServiceItem $beans;
    private ProductServiceItem $empty;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->actingAs($this->company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);
        foreach (['manage-products', 'manage-stock'] as $permission) {
            if (!$this->company->can($permission)) {
                $this->markTestSkipped("Test company lacks {$permission}.");
            }
        }

        $this->warehouse = Warehouse::create(['name' => 'List Test Cafe', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0',
            'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $kg = ProductServiceUnit::firstOrCreate(['unit_name' => 'kg', 'created_by' => 950], ['creator_id' => 950])->id;

        $this->beans = $this->item('ListTest Beans', $kg, 0);
        $this->empty = $this->item('ListTest Empty Sachet', $kg, 0);
        $this->withRecipe = $this->item('ListTest Latte', null, 18);
        $this->withoutRecipe = $this->item('ListTest Cake', null, 30);

        WarehouseStock::create(['product_id' => $this->beans->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 2.5]);
        WarehouseStock::create(['product_id' => $this->empty->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 0]);

        $recipe = Recipe::create(['product_id' => $this->withRecipe->id, 'yield_quantity' => 1, 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $recipe->items()->create(['ingredient_id' => $this->beans->id, 'quantity' => 20, 'unit' => 'g']);
    }

    private function item(string $name, ?int $unit, float $sale): ProductServiceItem
    {
        return ProductServiceItem::create(['name' => $name, 'sku' => uniqid('LT'), 'sale_price' => $sale, 'purchase_price' => 50,
            'unit' => $unit, 'type' => 'product', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
    }

    /** The props Inertia would send to the page. */
    private function props(string $url): array
    {
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $version])
            ->assertOk()->json('props');
    }

    public function test_recipes_tabs_split_menu_items_by_whether_they_have_a_recipe(): void
    {
        $with = collect($this->props(route('product-service.recipes.index', ['view' => 'with', 'search' => 'ListTest']))['items']['data'])->pluck('name');
        $without = collect($this->props(route('product-service.recipes.index', ['view' => 'without', 'search' => 'ListTest']))['items']['data'])->pluck('name');
        $all = collect($this->props(route('product-service.recipes.index', ['search' => 'ListTest']))['items']['data'])->pluck('name');

        $this->assertSame(['ListTest Latte'], $with->all());
        $this->assertSame(['ListTest Cake'], $without->all());
        $this->assertEqualsCanonicalizing(['ListTest Latte', 'ListTest Cake'], $all->all());
    }

    public function test_recipes_summary_counts_add_up_and_cost_is_shown(): void
    {
        $props = $this->props(route('product-service.recipes.index', ['search' => 'ListTest Latte']));

        $this->assertSame($props['summary']['total'], $props['summary']['with_recipe'] + $props['summary']['without_recipe']);
        $row = $props['items']['data'][0];
        $this->assertEqualsWithDelta(1.0, $row['cost'], 0.0001, '20 g of beans at 50 per kg');   // 0.02 kg x 50
        $this->assertEqualsWithDelta(17.0, $row['margin'], 0.0001);
    }

    public function test_recipes_sort_by_selling_price_descending(): void
    {
        $names = collect($this->props(route('product-service.recipes.index', ['search' => 'ListTest', 'sort' => 'sale_price', 'direction' => 'desc']))['items']['data'])->pluck('name');

        $this->assertSame(['ListTest Cake', 'ListTest Latte'], $names->all());
    }

    public function test_recipes_reject_an_unknown_sort(): void
    {
        $this->from(route('product-service.recipes.index'))->get(route('product-service.recipes.index', ['sort' => 'password']))->assertSessionHasErrors('sort');
    }

    public function test_stock_tabs_split_items_into_in_stock_and_out_of_stock(): void
    {
        $in = collect($this->props(route('product-service.stock.index', ['view' => 'in', 'search' => 'ListTest']))['stocks']['data'])->pluck('name');
        $out = collect($this->props(route('product-service.stock.index', ['view' => 'out', 'search' => 'ListTest']))['stocks']['data'])->pluck('name');

        $this->assertSame(['ListTest Beans'], $in->all());
        $this->assertEqualsCanonicalizing(['ListTest Empty Sachet', 'ListTest Latte', 'ListTest Cake'], $out->all());
    }

    public function test_stock_shows_decimals_and_the_unit_and_sorts_by_quantity(): void
    {
        $props = $this->props(route('product-service.stock.index', ['search' => 'ListTest', 'sort' => 'quantity', 'direction' => 'desc']));
        $first = $props['stocks']['data'][0];

        $this->assertSame('ListTest Beans', $first['name']);
        $this->assertEqualsWithDelta(2.5, (float) $first['total_quantity'], 0.0001);
        $this->assertSame('kg', $first['unit_name']);
        $this->assertSame(['total', 'in_stock', 'out_of_stock'], array_keys($props['summary']));
    }

    public function test_the_old_name_filter_still_works_on_the_stock_page(): void
    {
        $names = collect($this->props(route('product-service.stock.index', ['name' => 'ListTest Beans']))['stocks']['data'])->pluck('name');

        $this->assertSame(['ListTest Beans'], $names->all());
    }

    public function test_movement_summary_is_net_of_voided_sales_and_tabs_filter_by_type(): void
    {
        $base = ['product_id' => $this->beans->id, 'warehouse_id' => $this->warehouse->id, 'movement_date' => now()->toDateString(),
            'creator_id' => 950, 'created_by' => 950, 'unit_cost' => 50];
        StockMovement::create($base + ['quantity' => -0.04, 'total_cost' => 2.0, 'movement_type' => 'pos_sale']);
        StockMovement::create($base + ['quantity' => 0.04, 'total_cost' => 2.0, 'movement_type' => 'pos_void']);
        StockMovement::create($base + ['quantity' => -0.5, 'total_cost' => 25.0, 'movement_type' => 'adjustment', 'reason' => 'Spillage']);

        $props = $this->props(route('product-service.stock.movements', ['search' => 'ListTest Beans']));

        $this->assertSame(3, $props['summary']['total']);
        $this->assertEqualsWithDelta(0.0, $props['summary']['sold_cost'], 0.001, 'The voided sale cancels the sold cost.');
        $this->assertSame(1, $props['summary']['voided']);
        $this->assertSame(1, $props['summary']['adjustments']);

        $adjustments = collect($this->props(route('product-service.stock.movements', ['search' => 'ListTest Beans', 'type' => 'adjustment']))['movements']['data']);
        $this->assertCount(1, $adjustments);
        $this->assertSame('Spillage', $adjustments[0]['reason']);
    }
}
