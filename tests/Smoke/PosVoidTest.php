<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Account\Models\BankAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Pos\Models\Pos;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\ProductServiceUnit;
use Workdo\ProductService\Models\Recipe;
use Workdo\ProductService\Models\StockMovement;
use Workdo\ProductService\Models\WarehouseStock;

/** Voiding a POS sale puts back the stock, the money and the accounting entries, and the sale stays on record. */
class PosVoidTest extends TestCase
{
    use ClosedMonthReports;
    use DatabaseTransactions;

    private User $company;
    private Warehouse $warehouse;
    private ProductServiceItem $water;
    private ProductServiceItem $latte;
    private ProductServiceItem $beans;
    private BankAccount $bank;
    private int $counterId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->actingAs($this->company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1)),
        ]);
        if (!$this->company->can('create-pos') || !$this->company->can('void-pos-orders')) {
            $this->markTestSkipped('Test company lacks create-pos / void-pos-orders.');
        }

        $this->warehouse = Warehouse::create(['name' => 'Void Test Cafe', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0',
            'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $this->bank = BankAccount::where('created_by', 950)->whereNotNull('gl_account_id')->firstOrFail();
        $this->counterId = \Workdo\Pos\Models\PosBillingCounter::create(['name' => 'Void Test Counter', 'code' => 'VT' . uniqid(), 'status' => true,
            'bank_account_id' => $this->bank->id, 'creator_id' => 950, 'created_by' => 950])->id;

        $kg = ProductServiceUnit::firstOrCreate(['unit_name' => 'kg', 'created_by' => 950], ['creator_id' => 950])->id;
        $this->water = $this->item('Void Test Water', null, 2, 0.5);
        $this->beans = $this->item('Void Test Beans', $kg, 0, 60);
        $this->latte = $this->item('Void Test Latte', null, 20, 0);

        WarehouseStock::create(['product_id' => $this->water->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 10]);
        WarehouseStock::create(['product_id' => $this->beans->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 1]);

        $recipe = Recipe::create(['product_id' => $this->latte->id, 'yield_quantity' => 1, 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $recipe->items()->create(['ingredient_id' => $this->beans->id, 'quantity' => 22, 'unit' => 'g']);
    }

    private function item(string $name, ?int $unit, float $sale, float $purchase): ProductServiceItem
    {
        return ProductServiceItem::create(['name' => $name, 'sku' => uniqid(), 'sale_price' => $sale, 'purchase_price' => $purchase,
            'unit' => $unit, 'type' => 'product', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
    }

    private function onHand(ProductServiceItem $item): float
    {
        return (float) WarehouseStock::where('warehouse_id', $this->warehouse->id)->where('product_id', $item->id)->value('quantity');
    }

    private function sell(): Pos
    {
        $this->from('/pos/create')->post(route('pos.store'), [
            'customer_id' => null, 'warehouse_id' => $this->warehouse->id, 'pos_date' => '2026-11-20', 'billing_counter_id' => $this->counterId,
            'items' => [
                ['id' => $this->water->id, 'quantity' => 2, 'price' => 2],
                ['id' => $this->latte->id, 'quantity' => 3, 'price' => 20],
            ],
            'tax_amount' => 0, 'discount' => 0,
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        return Pos::where('warehouse_id', $this->warehouse->id)->firstOrFail();
    }

    public function test_voiding_a_sale_restores_stock_money_and_accounting(): void
    {
        $bankBefore = (float) $this->bank->fresh()->current_balance;
        $sale = $this->sell();

        // The recipe item took its beans (3 x 22 g), the plain item took itself.
        $this->assertEqualsWithDelta(1 - 0.066, $this->onHand($this->beans), 1e-6);
        $this->assertEqualsWithDelta(8.0, $this->onHand($this->water), 1e-6);
        $this->assertEqualsWithDelta($bankBefore + 64, (float) $this->bank->fresh()->current_balance, 0.001);

        $this->post(route('pos.void', $sale->id), ['reason' => 'Customer cancelled'])
            ->assertSessionHas('success')->assertSessionHasNoErrors();

        $sale->refresh();
        $this->assertSame('cancelled', $sale->status);
        $this->assertSame('Customer cancelled', $sale->void_reason);
        $this->assertNotNull($sale->voided_at);

        $this->assertEqualsWithDelta(1.0, $this->onHand($this->beans), 1e-6);
        $this->assertEqualsWithDelta(10.0, $this->onHand($this->water), 1e-6);
        $this->assertEqualsWithDelta($bankBefore, (float) $this->bank->fresh()->current_balance, 0.001);

        $this->assertSame(0, JournalEntry::where('reference_id', $sale->id)->whereIn('reference_type', ['pos_sale', 'pos_sale_cogs'])->where('status', 'posted')->count());
        $this->assertTrue(JournalEntry::where('reference_id', $sale->id)->where('reference_type', 'pos_sale_reversal')->exists());
        $this->assertSame(1, StockMovement::where('reference_id', $sale->id)->where('movement_type', 'pos_void')->count());
    }

    /** The same in a closed month: recipe items return their ingredients, and the journals of the sale stay in their month. */
    public function test_a_sale_of_a_closed_month_is_voided_with_its_recipe_items(): void
    {
        $bankBefore = (float) $this->bank->fresh()->current_balance;
        $sale = $this->sell();
        $this->closeThrough(950, '2026-11-30');

        $this->post(route('pos.void', $sale->id), ['reason' => 'Closed month'])->assertSessionHas('success');

        $this->assertSame('cancelled', $sale->fresh()->status);
        $this->assertEqualsWithDelta(1.0, $this->onHand($this->beans), 1e-6);
        $this->assertEqualsWithDelta(10.0, $this->onHand($this->water), 1e-6);
        $this->assertEqualsWithDelta($bankBefore, (float) $this->bank->fresh()->current_balance, 0.001);
        $originals = JournalEntry::where('reference_id', $sale->id)->whereIn('reference_type', ['pos_sale', 'pos_sale_cogs'])->get();
        $this->assertSame(['posted', 'posted'], $originals->pluck('status')->all());
        $this->assertSame(['posted', 'posted'], JournalEntry::whereIn('reversal_of_id', $originals->pluck('id'))->pluck('status')->all());
    }

    public function test_a_voided_sale_cannot_be_voided_again(): void
    {
        $sale = $this->sell();
        $this->post(route('pos.void', $sale->id), ['reason' => 'first']);

        $this->post(route('pos.void', $sale->id), ['reason' => 'second'])->assertSessionHas('error');

        $this->assertEqualsWithDelta(10.0, $this->onHand($this->water), 1e-6, 'Stock must not be restored twice.');
    }

    public function test_a_reason_is_required(): void
    {
        $sale = $this->sell();

        $this->post(route('pos.void', $sale->id), ['reason' => ''])->assertSessionHasErrors('reason');

        $this->assertSame('completed', $sale->fresh()->status);
    }

    public function test_another_company_cannot_void_the_sale(): void
    {
        $sale = $this->sell();
        $other = User::where('type', 'company')->where('id', '!=', 950)->first();
        if (!$other || !$other->can('void-pos-orders')) {
            $this->markTestSkipped('No second company with the permission to compare against.');
        }

        $response = $this->actingAs($other)
            ->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($other->security_version ?? 1))])
            ->post(route('pos.void', $sale->id), ['reason' => 'not mine']);

        // Refused outright (the sale is not even visible to another company), or turned back with an error.
        $this->assertTrue(in_array($response->getStatusCode(), [403, 404], true) || session()->has('error'));

        $this->assertSame('completed', $sale->fresh()->status);
    }
}
