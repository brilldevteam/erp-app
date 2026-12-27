<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\InvoiceReversionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\ProductService\Services\StockCosting;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/**
 * Finance phase 2 E1a (PROVISIONAL, shadow mode): cost history per stock change. Checks: moving average, unknown units
 * never take a later cost, outflows keep their own cost and reversals mirror it, a source line is recorded once per
 * generation, receipts come in at order price, bills at their posted debit share, transfers keep the average, an
 * adjustment increase is unknown, other companies and services are not costed, nothing is written while switched off,
 * and no journal or stock figure changes because of it.
 */
class StockCostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const PRODUCT = 1287;   // Brill stock product
    private const WAREHOUSE = 9;    // Brill Main Warehouse

    private StockCosting $costing;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_costing_products')->where('created_by', self::COMPANY)->delete();
        $this->switch('on');
        $this->costing = app(StockCosting::class);
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function switch(string $value, int $company = self::COMPANY): void
    {
        setSetting(StockCosting::ENABLED, $value, $company);
        Cache::forget('company_settings_'.$company);
    }

    private function row(): object
    {
        return DB::table('stock_costing_products')->where('created_by', self::COMPANY)->where('product_id', self::PRODUCT)->first();
    }

    private function layers(string $type, int $id): array
    {
        return DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->where('source_type', $type)->where('source_id', $id)->orderBy('id')->get()->all();
    }

    public function test_average_unknown_units_snapshot_reversal_and_generations(): void
    {
        $c = $this->costing;
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 5.0, 'qa', 1, 'a', '2026-12-01');
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 7.0, 'qa', 2, 'a', '2026-12-02');
        $this->assertSame(['20.0000', '120.00'], [$this->row()->known_quantity, $this->row()->known_value]);

        $c->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 5, 'sales_invoice', 900, 'item:1:w9', '2026-12-03');
        $out = $this->layers('sales_invoice', 900)[0];
        $this->assertSame(['-5.0000', '6.000000', '-30.00'], [$out->quantity, $out->unit_cost, $out->value], 'out at the average 6.00');
        $this->assertEqualsWithDelta(6.0, $c->outCost(self::COMPANY, 'sales_invoice', 900, 'item:1:'), 0.000001);

        // Unknown units: counted, never valued, and they do not change the average.
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, null, 'qa', 3, 'a', '2026-12-04');
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 5, 9.0, 'qa', 4, 'a', '2026-12-05');
        $row = $this->row();
        $this->assertSame(['20.0000', '135.00', '4.0000'], [$row->known_quantity, $row->known_value, $row->unknown_quantity]);

        // The reverted sale comes back at its own 6.00, not today's 6.75.
        $this->assertSame(1, $c->reverseSource(self::COMPANY, 'sales_invoice', 900, '2026-12-06'));
        $this->assertSame(['25.0000', '165.00'], [$this->row()->known_quantity, $this->row()->known_value]);
        $this->assertSame(0, $c->reverseSource(self::COMPANY, 'sales_invoice', 900, '2026-12-06'), 'a second reversal does nothing');

        // Recorded once per source line; a repost after the reversal is the next generation.
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 3, 5.0, 'qa', 5, 'a', '2026-12-07');
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 3, 5.0, 'qa', 5, 'a', '2026-12-07');
        $this->assertCount(1, $this->layers('qa', 5));
        $c->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 5, 'sales_invoice', 900, 'item:1:w9', '2026-12-08');
        $this->assertSame(['sales_invoice:900:item:1:w9:out:g1', 'sales_invoice:900:item:1:w9:out:g1:rev:g1', 'sales_invoice:900:item:1:w9:out:g2'],
            array_map(fn ($l) => $l->source_key, $this->layers('sales_invoice', 900)));

        // Taking every known unit takes all their value; the rest leave as unknown.
        $all = (float) $this->row()->known_quantity;
        $c->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, $all + 4, 'qa_out', 1, null, '2026-12-09');
        $row = $this->row();
        $this->assertSame(['0.0000', '0.00', '0.0000'], [$row->known_quantity, $row->known_value, $row->unknown_quantity]);
    }

    public function test_transfer_keeps_the_average_and_adjustment_increase_is_unknown(): void
    {
        $c = $this->costing;
        $c->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 5.0, 'qa', 1, 'a', '2026-12-01');
        $c->transfer(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 99999, 4, 77, '2026-12-02');
        $this->assertSame(['10.0000', '50.00'], [$this->row()->known_quantity, $this->row()->known_value]);
        $pair = $this->layers('transfer', 77);
        $this->assertSame(['transfer_out', 'transfer_in'], array_column($pair, 'event'));
        $this->assertSame([9, 99999], array_map(fn ($l) => (int) $l->warehouse_id, $pair));
        $this->assertSame(2, $c->reverseSource(self::COMPANY, 'transfer', 77, '2026-12-03'));
        $this->assertSame(['10.0000', '50.00'], [$this->row()->known_quantity, $this->row()->known_value]);

        $product = ProductServiceItem::findOrFail(self::PRODUCT);
        $up = app(StockAdjustmentService::class)->adjust($product, self::WAREHOUSE, 'increase', 3, 'QA found');
        $this->assertSame('3.0000', $this->layers('stock_adjustment', $up->id)[0]->unknown_quantity, 'purchase price is not a real cost');
        $down = app(StockAdjustmentService::class)->adjust($product, self::WAREHOUSE, 'decrease', 2, 'QA damaged');
        $layer = $this->layers('stock_adjustment', $down->id)[0];
        $this->assertSame(['-2.0000', '5.000000', '-10.00'], [$layer->quantity, $layer->unit_cost, $layer->value]);
    }

    public function test_receipt_at_order_price_bill_at_posted_share_and_revert(): void
    {
        foreach ([GoodsReceiptPolicy::ENABLED => 'on', GrniPosting::INVENTORY_ACCOUNT => (string) ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->value('id')] as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
        Cache::forget('company_settings_'.self::COMPANY);
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-E1A-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => self::PRODUCT, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $line->save();
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();

        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line->id => 6], 'receive' => 1])->assertSessionHasNoErrors();
        $this->assertSame(['6.0000', '30.00'], [$this->row()->known_quantity, $this->row()->known_value], 'receipt in at order price');
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count(), 'shadow costing posts no journal');

        // Bill of 10 at 5.50: 6 were received; the other 4 come in at the bill's posted share (55.00 / 10 = 5.50).
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line->id => 10], self::COMPANY);
        $item = $bill->items()->firstOrFail();
        $item->forceFill(['unit_price' => 5.5, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 55])->save();
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => 55, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 55])->save();
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $vendor)->update(['allow_bill_before_receipt' => true]);
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertSame('posted', $bill->fresh()->status, (string) session('error'));
        $billLayer = $this->layers('purchase_invoice', $bill->id)[0];
        $this->assertSame(['4.0000', '5.500000', '22.00'], [$billLayer->quantity, $billLayer->unit_cost, $billLayer->value]);
        // E1b: the 6 received units are re-costed to the bill price (6 x 0.50 = 3.00), so 30 + 22 + 3.
        $this->assertSame(['10.0000', '55.00'], [$this->row()->known_quantity, $this->row()->known_value]);

        app(InvoiceReversionService::class)->removePurchaseStock(PurchaseInvoice::findOrFail($bill->id));
        $this->assertSame(['6.0000', '30.00'], [$this->row()->known_quantity, $this->row()->known_value], 'bill layers reversed at their own cost');
    }

    public function test_switch_off_other_company_and_services_are_not_costed_and_report(): void
    {
        $service = (int) DB::table('product_service_items')->where('created_by', self::COMPANY)->where('type', 'service')->value('id');
        $this->assertNull($this->costing->in(self::COMPANY, $service, self::WAREHOUSE, 1, 5.0, 'qa', 1, 'a', '2026-12-01'));
        $foreign = (int) DB::table('product_service_items')->where('created_by', '!=', self::COMPANY)->where('type', 'product')->value('id');
        $this->assertNull($this->costing->in(self::COMPANY, $foreign, self::WAREHOUSE, 1, 5.0, 'qa', 1, 'a', '2026-12-01'));

        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, 5.0, 'qa', 9, 'a', '2026-12-01');
        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'inventory-costing-diagnostics']))->assertOk()->json();
        $row = collect($data['rows'])->first(fn ($r) => str_starts_with((string) ($r['product'] ?? ''), 'Mobile App Guidebook Design'));
        $this->assertNotNull($row);
        $this->assertEqualsWithDelta(10.0, $row['known_value'], 0.001);
        $onHand = (float) DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->sum('quantity');
        $this->assertEqualsWithDelta($onHand - 2, $row['difference'], 0.0001);
        $this->get(route('double-entry.reports.finance.excel', ['report' => 'inventory-costing-diagnostics']))->assertOk();

        $this->switch('off');
        $before = DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->count();
        $product = ProductServiceItem::findOrFail(self::PRODUCT);
        app(StockAdjustmentService::class)->adjust($product, self::WAREHOUSE, 'increase', 1, 'QA off');
        $this->assertNull($this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 1, 5.0, 'qa', 10, 'a', '2026-12-01'));
        $this->assertSame($before, DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->count());
        $this->assertSame([], $this->getJson(route('double-entry.reports.finance.show', ['report' => 'inventory-costing-diagnostics']))->json('rows'));
        $this->put(route('product-service.stock-counts.costing-switch'), ['enabled' => 1])->assertSessionHasNoErrors();
        $this->assertTrue(StockCosting::enabled(self::COMPANY), 'switch on with the permission (tests run with the provisional lock open)');
    }
}
