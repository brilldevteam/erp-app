<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\ProductService\Models\ProductServiceCategory;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;

/**
 * Inventory fixes found in the live test (2026-12-05):
 * - stock typed on the product form is written to Stock Movements,
 * - services are not offered or accepted as recipe ingredients,
 * - raw materials used in a recipe are not listed as menu items.
 */
class InventoryRecipeFixesTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Warehouse $warehouse;
    private int $kg;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->actingAs($this->company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);
        foreach (['manage-products', 'create-products', 'edit-products', 'manage-stock'] as $permission) {
            if (!$this->company->can($permission)) {
                $this->markTestSkipped("Test company lacks {$permission}.");
            }
        }

        $this->warehouse = Warehouse::create(['name' => 'Fix Test Store', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0',
            'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $this->kg = ProductServiceUnit::firstOrCreate(['unit_name' => 'kg', 'created_by' => 950], ['creator_id' => 950])->id;
    }

    private function item(string $name, float $sale, string $type = 'product'): ProductServiceItem
    {
        return ProductServiceItem::create(['name' => $name, 'sku' => uniqid('FX'), 'sale_price' => $sale, 'purchase_price' => 4,
            'unit' => $type === 'service' ? null : $this->kg, 'type' => $type, 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
    }

    private function props(string $url): array
    {
        $version = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $version])
            ->assertOk()->json('props');
    }

    public function test_product_form_stock_is_written_to_stock_movements(): void
    {
        $category = ProductServiceCategory::firstOrCreate(['name' => 'Fix Test', 'created_by' => 950], ['color' => '#000000', 'creator_id' => 950]);
        $payload = ['name' => 'FixTest Milk', 'sku' => uniqid('FX'), 'category_id' => $category->id, 'sale_price' => 10, 'purchase_price' => 0,
            'unit' => $this->kg, 'quantity' => 5, 'warehouse_id' => $this->warehouse->id, 'type' => 'product'];

        $this->post(route('product-service.items.store'), $payload)->assertSessionHasNoErrors();
        $item = ProductServiceItem::where('name', 'FixTest Milk')->where('created_by', 950)->firstOrFail();

        $moves = fn () => StockMovement::where('product_id', $item->id)->orderBy('id')->get();
        $this->assertSame(['5.0000'], $moves()->pluck('quantity')->all());

        // Editing the quantity records only the difference; saving the same quantity adds nothing.
        $this->put(route('product-service.items.update', $item), $payload + ['description' => null])->assertSessionHasNoErrors();
        $this->assertCount(1, $moves());
        $this->put(route('product-service.items.update', $item), ['quantity' => 3] + $payload + ['description' => null])->assertSessionHasNoErrors();
        $this->assertSame(['5.0000', '-2.0000'], $moves()->pluck('quantity')->all());
        $this->assertSame('Stock count correction', $moves()->last()->reason);

        // The edit form sends the stock as loaded ("3.0000"), and decimal stock (litres, kilos) must save too.
        $this->put(route('product-service.items.update', $item), ['quantity' => '3.0000', 'name' => 'FixTest Milk 2'] + $payload + ['description' => null])
            ->assertSessionHasNoErrors();
        $this->assertCount(2, $moves());
        $this->put(route('product-service.items.update', $item), ['quantity' => '21.6'] + $payload + ['description' => null])
            ->assertSessionHasNoErrors();
        $this->assertSame('18.6000', $moves()->last()->quantity);
        $this->assertSame(21.6, (float) $item->warehouseStocks()->sum('quantity'));
    }

    public function test_services_are_not_recipe_ingredients(): void
    {
        $latte = $this->item('FixTest Latte', 15);
        $beans = $this->item('FixTest Beans', 0);
        $fee = $this->item('FixTest Fee', 100, 'service');

        $names = collect($this->props(route('product-service.recipes.edit', $latte))['ingredients'])->pluck('name');
        $this->assertContains('FixTest Beans', $names);
        $this->assertNotContains('FixTest Fee', $names);

        $line = fn ($id) => ['ingredient_id' => $id, 'quantity' => 1, 'unit' => 'kg', 'waste_percent' => 0];
        $this->put(route('product-service.recipes.update', $latte), ['lines' => [$line($beans->id), $line($fee->id)]])
            ->assertSessionHasErrors('lines');
        // The cost typed on the recipe page is saved as the ingredient's purchase price; costs of items not in the recipe are ignored.
        $this->put(route('product-service.recipes.update', $latte), ['lines' => [$line($beans->id)], 'costs' => [$beans->id => 62.5, $fee->id => 1]])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Recipe::where('product_id', $latte->id)->firstOrFail()->items()->count());
        $this->assertSame('62.50', $beans->fresh()->purchase_price);
        $this->assertSame('4.00', $fee->fresh()->purchase_price);
        $this->assertSame(62.5, (float) collect($this->props(route('product-service.recipes.index', ['search' => 'FixTest Latte']))['items']['data'])->firstWhere('name', 'FixTest Latte')['cost']);
    }

    public function test_raw_materials_in_a_recipe_are_not_menu_items(): void
    {
        $latte = $this->item('FixTest Latte', 15);
        $milk = $this->item('FixTest Milk', 10);
        $cake = $this->item('FixTest Cake', 20);

        $names = fn () => collect($this->props(route('product-service.recipes.index', ['search' => 'FixTest']))['items']['data'])->pluck('name')->sort()->values()->all();
        $this->assertSame(['FixTest Cake', 'FixTest Latte', 'FixTest Milk'], $names());

        $recipe = Recipe::create(['product_id' => $latte->id, 'yield_quantity' => 1, 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $recipe->items()->create(['ingredient_id' => $milk->id, 'quantity' => 0.2, 'unit' => 'kg']);

        $this->assertSame(['FixTest Cake', 'FixTest Latte'], $names());
        $this->assertNotNull($cake);
    }
}
