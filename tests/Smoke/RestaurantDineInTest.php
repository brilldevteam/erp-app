<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Models\Warehouse;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosBillingCounter;
use Workdo\Pos\Models\PosKitchenOrder;
use Workdo\Pos\Models\PosKitchenOrderItem;
use Workdo\Pos\Models\PosTable;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Models\WarehouseStock;

/** Restaurant part of POS: tables, dine-in orders, kitchen flow, billing through the normal sale, company isolation. */
class RestaurantDineInTest extends TestCase
{
    use DatabaseTransactions;

    private User $company;
    private ProductServiceItem $dish;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(950);
        $this->be($this->company);
        $this->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1))]);
        foreach (['manage-pos-tables', 'manage-pos-kitchen', 'view-pos-kitchen-screen'] as $p) {
            if (!$this->company->can($p)) {
                $this->markTestSkipped("Test company lacks {$p} (run the Pos migrations).");
            }
        }
        $this->dish = ProductServiceItem::create(['name' => 'KOT Test Burger', 'sku' => uniqid(), 'sale_price' => 30, 'purchase_price' => 10,
            'type' => 'product', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
    }

    protected function tearDown(): void
    {
        // Company settings are cached outside the database transaction; do not leave a test industry behind.
        \Illuminate\Support\Facades\Cache::forget('company_settings_950');
        \Illuminate\Support\Facades\Cache::forget('company_settings_950_public');
        parent::tearDown();
    }

    private function table(int $owner = 950, ?string $name = null): PosTable
    {
        return PosTable::create(['name' => $name ?? 'T' . uniqid(), 'seats' => 4, 'is_active' => true, 'creator_id' => $owner, 'created_by' => $owner]);
    }

    private function otherCompanyOrder(): PosKitchenOrder
    {
        $other = User::factory()->create(['type' => 'company', 'created_by' => null]);

        return PosKitchenOrder::create(['order_number' => '#KOT00001', 'status' => 'open', 'creator_id' => $other->id, 'created_by' => $other->id]);
    }

    public function test_full_dine_in_flow_and_billing_closes_the_order_once(): void
    {
        $table = $this->table();
        $this->post(route('pos.kitchen.open'), ['pos_table_id' => $table->id])->assertRedirect();
        $order = PosKitchenOrder::where('pos_table_id', $table->id)->firstOrFail();
        // Opening the same table again returns the same order.
        $this->post(route('pos.kitchen.open'), ['pos_table_id' => $table->id]);
        $this->assertSame(1, PosKitchenOrder::where('pos_table_id', $table->id)->count());

        $this->post(route('pos.kitchen.items.add', $order->id), ['product_id' => $this->dish->id, 'quantity' => 2])->assertSessionHasNoErrors();
        $this->post(route('pos.kitchen.items.add', $order->id), ['product_id' => $this->dish->id, 'quantity' => 1]);
        $line = $order->items()->firstOrFail();
        $this->assertSame(3, $line->quantity, 'same dish merges while not sent');

        $this->post(route('pos.kitchen.send', $order->id));
        $this->assertSame('sent', $line->refresh()->status);
        $this->put(route('pos.kitchen.items.update', [$order->id, $line->id]), ['quantity' => 1])->assertStatus(422);

        foreach (['preparing', 'ready', 'served'] as $expected) {
            $this->post(route('pos.kitchen.advance', $line->id));
            $this->assertSame($expected, $line->refresh()->status);
        }
        $this->post(route('pos.kitchen.advance', $line->id))->assertStatus(422);

        // Bill it through the normal POS sale.
        $warehouse = Warehouse::create(['name' => 'KOT WH', 'address' => 'T', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        WarehouseStock::create(['product_id' => $this->dish->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10]);
        $bank = \Workdo\Account\Models\BankAccount::where('created_by', 950)->whereNotNull('gl_account_id')->firstOrFail();
        $counter = PosBillingCounter::create(['name' => 'KOT C', 'code' => 'K' . uniqid(), 'status' => true, 'bank_account_id' => $bank->id, 'creator_id' => 950, 'created_by' => 950]);
        $payload = ['warehouse_id' => $warehouse->id, 'billing_counter_id' => $counter->id, 'kitchen_order_id' => $order->id, 'kitchen_order_key' => PosKitchenOrder::linesKey($order->items()->get()), 'pos_date' => '2026-12-15',
            'items' => [['id' => $this->dish->id, 'quantity' => 3, 'price' => 30]], 'tax_amount' => 0, 'discount' => 0];
        $this->from('/pos/create')->post(route('pos.store'), $payload)->assertSessionHasNoErrors()->assertSessionHas('success');

        $order->refresh();
        $this->assertSame('paid', $order->status);
        $this->assertNotNull($order->pos_id);
        $this->assertTrue(Pos::whereKey($order->pos_id)->exists());
        // The order is closed, so billing it again is refused and no second sale appears.
        $before = Pos::where('warehouse_id', $warehouse->id)->count();
        $this->from('/pos/create')->post(route('pos.store'), $payload)->assertSessionHasErrors('kitchen_order_id');
        $this->assertSame($before, Pos::where('warehouse_id', $warehouse->id)->count());
    }

    /** A waiter adds a dish while the cashier has the bill open: the sale must stop, not serve the new dish for free. */
    public function test_a_bill_opened_before_the_order_changed_is_refused(): void
    {
        $order = PosKitchenOrder::create(['order_number' => '#KOT09996', 'status' => 'open', 'creator_id' => 950, 'created_by' => 950]);
        $this->post(route('pos.kitchen.items.add', $order->id), ['product_id' => $this->dish->id, 'quantity' => 1]);
        $key = PosKitchenOrder::linesKey($order->items()->get());
        $warehouse = Warehouse::create(['name' => 'KOT WH', 'address' => 'T', 'city' => 'Doha', 'zip_code' => '0', 'is_active' => true, 'creator_id' => 950, 'created_by' => 950]);
        WarehouseStock::create(['product_id' => $this->dish->id, 'warehouse_id' => $warehouse->id, 'quantity' => 10]);
        $bank = \Workdo\Account\Models\BankAccount::where('created_by', 950)->whereNotNull('gl_account_id')->firstOrFail();
        $counter = PosBillingCounter::create(['name' => 'KOT C', 'code' => 'K' . uniqid(), 'status' => true, 'bank_account_id' => $bank->id, 'creator_id' => 950, 'created_by' => 950]);
        $payload = ['warehouse_id' => $warehouse->id, 'billing_counter_id' => $counter->id, 'kitchen_order_id' => $order->id, 'kitchen_order_key' => $key,
            'pos_date' => '2026-12-15', 'items' => [['id' => $this->dish->id, 'quantity' => 1, 'price' => 30]], 'tax_amount' => 0, 'discount' => 0];

        $this->post(route('pos.kitchen.items.add', $order->id), ['product_id' => $this->dish->id, 'quantity' => 3, 'notes' => 'no onions']);
        $this->from('/pos/create')->post(route('pos.store'), $payload)->assertSessionHasErrors('pos');
        $this->assertSame('open', $order->refresh()->status);
        $this->assertSame(0, Pos::where('warehouse_id', $warehouse->id)->count());
        $this->assertSame(0, $order->items()->where('status', 'served')->count());
        $this->from('/pos/create')->post(route('pos.store'), array_diff_key($payload, ['kitchen_order_key' => 1]))->assertSessionHasErrors('kitchen_order_key');

        $payload['kitchen_order_key'] = PosKitchenOrder::linesKey($order->items()->get());
        $payload['items'][0]['quantity'] = 4;
        $this->from('/pos/create')->post(route('pos.store'), $payload)->assertSessionHasNoErrors();
        $this->assertSame('paid', $order->refresh()->status);
    }

    public function test_a_kitchen_note_can_be_set_kept_and_cleared_before_sending(): void
    {
        $order = PosKitchenOrder::create(['order_number' => '#KOT09995', 'status' => 'open', 'creator_id' => 950, 'created_by' => 950]);
        $this->post(route('pos.kitchen.items.add', $order->id), ['product_id' => $this->dish->id]);
        $line = $order->items()->firstOrFail();
        $this->put(route('pos.kitchen.items.update', [$order->id, $line->id]), ['quantity' => 1, 'notes' => 'no onions']);
        $this->assertSame('no onions', $line->refresh()->notes);
        $this->put(route('pos.kitchen.items.update', [$order->id, $line->id]), ['quantity' => 2]);
        $this->assertSame('no onions', $line->refresh()->notes, 'changing the quantity keeps the note');
        $this->put(route('pos.kitchen.items.update', [$order->id, $line->id]), ['quantity' => 2, 'notes' => '']);
        $this->assertNull($line->refresh()->notes);
    }

    public function test_other_companys_data_cannot_be_touched(): void
    {
        $foreign = $this->otherCompanyOrder();
        $foreignTable = $this->table($foreign->created_by);

        $this->get(route('pos.kitchen.order', $foreign->id))->assertNotFound();
        $this->post(route('pos.kitchen.items.add', $foreign->id), ['product_id' => $this->dish->id])->assertNotFound();
        $this->post(route('pos.kitchen.send', $foreign->id))->assertNotFound();
        $this->post(route('pos.kitchen.cancel', $foreign->id))->assertNotFound();
        $this->post(route('pos.kitchen.open'), ['pos_table_id' => $foreignTable->id])->assertNotFound();
        $this->put(route('pos.tables.update', $foreignTable->id), ['name' => 'X', 'seats' => 2, 'is_active' => true])->assertNotFound();
        $this->delete(route('pos.tables.destroy', $foreignTable->id))->assertNotFound();
        $this->assertTrue(PosTable::whereKey($foreignTable->id)->where('name', '!=', 'X')->exists());
        $this->assertSame('open', $foreign->refresh()->status);

        // Another company's dish cannot be added to our own order, nor an order of theirs billed on our sale.
        $mine = PosKitchenOrder::create(['order_number' => '#KOT09999', 'status' => 'open', 'creator_id' => 950, 'created_by' => 950]);
        $theirDish = ProductServiceItem::create(['name' => 'Foreign dish', 'sku' => uniqid(), 'sale_price' => 5, 'purchase_price' => 1, 'type' => 'product',
            'is_active' => true, 'creator_id' => $foreign->created_by, 'created_by' => $foreign->created_by]);
        $this->post(route('pos.kitchen.items.add', $mine->id), ['product_id' => $theirDish->id])->assertNotFound();
        $this->assertSame(0, $mine->items()->count());

        $item = PosKitchenOrderItem::create(['kitchen_order_id' => $foreign->id, 'product_id' => $theirDish->id, 'quantity' => 1, 'status' => 'sent', 'created_by' => $foreign->created_by]);
        $this->post(route('pos.kitchen.advance', $item->id))->assertNotFound();
        $this->assertSame('sent', $item->refresh()->status);
    }

    public function test_users_without_the_permission_are_refused(): void
    {
        \App\Services\Industry\Industry::set($this->company, 'restaurant');
        $staff = User::factory()->create(['type' => 'staff', 'created_by' => 950]);
        $this->be($staff);
        $this->get(route('pos.floor'))->assertForbidden();
        $this->get(route('pos.kitchen'))->assertForbidden();
        $this->get(route('pos.tables'))->assertForbidden();
        $this->post(route('pos.tables.store'), ['name' => 'Z', 'seats' => 2, 'is_active' => true])->assertForbidden();
        $this->post(route('pos.kitchen.open'), [])->assertForbidden();
    }

    public function test_table_rules(): void
    {
        $t = $this->table(950, 'DupName');
        $this->post(route('pos.tables.store'), ['name' => 'DupName', 'seats' => 4, 'is_active' => true])->assertSessionHasErrors('name');
        $this->post(route('pos.tables.store'), ['name' => 'Ok', 'seats' => 0, 'is_active' => true])->assertSessionHasErrors('seats');

        $order = PosKitchenOrder::create(['order_number' => '#KOT09998', 'pos_table_id' => $t->id, 'status' => 'open', 'creator_id' => 950, 'created_by' => 950]);
        $this->delete(route('pos.tables.destroy', $t->id))->assertSessionHas('error');
        $this->assertTrue(PosTable::whereKey($t->id)->exists(), 'a table with an open order is not deleted');
        $this->put(route('pos.tables.update', $t->id), ['name' => 'DupName', 'seats' => 4, 'is_active' => false])->assertSessionHas('error');
        $this->assertTrue((bool) $t->refresh()->is_active, 'a table with an open order stays on the floor');
        $this->put(route('pos.tables.update', $t->id), ['name' => 'DupName', 'seats' => 6, 'is_active' => true])->assertSessionHas('success');
        $this->post(route('pos.kitchen.cancel', $order->id));
        $this->delete(route('pos.tables.destroy', $t->id))->assertSessionHas('success');
    }

    public function test_waiter_can_cancel_a_sent_item_and_it_is_not_billed(): void
    {
        $order = PosKitchenOrder::create(['order_number' => '#KOT09997', 'status' => 'open', 'creator_id' => 950, 'created_by' => 950]);
        $line = PosKitchenOrderItem::create(['kitchen_order_id' => $order->id, 'product_id' => $this->dish->id, 'quantity' => 1, 'status' => 'sent', 'created_by' => 950]);
        $this->post(route('pos.kitchen.items.cancel', [$order->id, $line->id]))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $line->refresh()->status);
        $this->post(route('pos.kitchen.charge', $order->id))->assertSessionHas('error');
    }

    public function test_restaurant_pages_are_blocked_for_a_non_restaurant_company(): void
    {
        \App\Services\Industry\Industry::set($this->company, 'retail');
        $this->get(route('pos.floor'))->assertRedirect(route('dashboard'));
        $this->get(route('pos.kitchen'))->assertRedirect(route('dashboard'));
        \App\Services\Industry\Industry::set($this->company, 'restaurant');
        $this->get(route('pos.floor'))->assertOk();
    }
}
