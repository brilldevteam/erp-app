<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\Pos\Models\PosDiscount;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\WarehouseStock;

/**
 * POS discounts (CEO decision 2026-12-13): when rules overlap, the biggest discount wins on the screen and in the
 * books alike; a manual discount on top is only for staff with apply-pos-manual-discount.
 */
class PosDiscountTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private Warehouse $warehouse;
    private ProductServiceItem $latte;
    private PosBillingCounter $counter;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->signIn($this->company);
        if (!$this->company->can('create-pos')) {
            $this->markTestSkipped('Test company lacks create-pos.');
        }

        $this->warehouse = Warehouse::create(['name' => 'Discount Test Cafe', 'address' => 'Test', 'city' => 'Doha', 'zip_code' => '0',
            'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        $this->latte = ProductServiceItem::create(['name' => 'Discount Test Latte', 'sku' => uniqid(), 'sale_price' => 20,
            'purchase_price' => 6, 'type' => 'product', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        WarehouseStock::create(['product_id' => $this->latte->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 10]);
        $bank = \Workdo\Account\Models\BankAccount::where('created_by', 950)->whereNotNull('gl_account_id')->firstOrFail();
        $this->counter = PosBillingCounter::create(['name' => 'Discount Test Counter', 'code' => 'DT' . uniqid(), 'status' => true,
            'bank_account_id' => $bank->id, 'creator_id' => 950, 'created_by' => 950]);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function rule(string $type, float $value): PosDiscount
    {
        $rule = PosDiscount::create(['name' => "Test $type $value", 'discount_type' => $type, 'discount_value' => $value, 'min_quantity' => 1,
            'start_date' => today()->subDay(), 'end_date' => today()->addDay(), 'is_active' => 1, 'creator_id' => 950, 'created_by' => 950]);
        $rule->products()->attach($this->latte->id);

        return $rule;
    }

    private function sell(float $manualDiscount = 0)
    {
        return $this->from('/pos/create')->post(route('pos.store'), [
            'customer_id' => null, 'warehouse_id' => $this->warehouse->id, 'pos_date' => today()->toDateString(), 'billing_counter_id' => $this->counter->id,
            'items' => [['id' => $this->latte->id, 'quantity' => 3, 'price' => 20, 'discount_amount' => 0, 'tax_amount' => 0, 'manual_discount' => $manualDiscount]],
            'tax_amount' => 0, 'discount' => 0,
        ]);
    }

    private function saleTotal(): float
    {
        $sale = Pos::where('warehouse_id', $this->warehouse->id)->latest('id')->firstOrFail();

        return (float) JournalEntry::where('reference_type', 'pos_sale')->where('reference_id', $sale->id)->value('total_debit');
    }

    public function test_overlapping_rules_take_the_biggest_discount(): void
    {
        $this->rule('fixed', 1);
        $this->rule('percentage', 50);

        $this->sell()->assertSessionHasNoErrors()->assertSessionHas('success');

        // 3 x 20 = 60, 50% off (10 a unit) beats 1 off: the screen shows 30, the books say 30.
        $this->assertEqualsWithDelta(30, $this->saleTotal(), 0.001);
    }

    public function test_manual_discount_only_with_the_permission(): void
    {
        $cashier = User::forceCreate(['name' => 'Cashier', 'email' => 'cashier-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => 950, 'creator_id' => 950, 'is_enable_login' => 1, 'email_verified_at' => now()]);
        $cashier->givePermissionTo(Permission::whereIn('name', ['manage-pos', 'create-pos'])->get());
        $this->signIn($cashier);

        $this->sell(5)->assertSessionHasErrors('items.0.manual_discount');
        $this->assertSame(0, Pos::where('warehouse_id', $this->warehouse->id)->count());

        $cashier->givePermissionTo('apply-pos-manual-discount');
        $this->signIn($cashier->fresh());
        $this->sell(5)->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEqualsWithDelta(55, $this->saleTotal(), 0.001);
    }

    public function test_manual_discount_adds_to_a_rule_but_never_beyond_the_line_price(): void
    {
        $this->rule('percentage', 50);

        $this->sell(5)->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(25, $this->saleTotal(), 0.001);

        WarehouseStock::where('warehouse_id', $this->warehouse->id)->update(['quantity' => 10]);
        $this->sell(500)->assertSessionHasNoErrors();
        $sale = Pos::where('warehouse_id', $this->warehouse->id)->latest('id')->firstOrFail();
        $this->assertEqualsWithDelta(60, (float) $sale->items()->value('item_discount_amount'), 0.001);
    }
}
