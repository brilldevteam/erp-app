<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\InvoiceReversionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Pos\Events\CompletePosReturn;
use Workdo\Pos\Events\CreatePos;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosReturn;
use Workdo\Pos\Services\PosVoidService;
use Workdo\ProductService\Listeners\CompletePosReturnListener;
use Workdo\ProductService\Listeners\PosCreateListener;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\ProductService\Services\StockCosting;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/**
 * Finance phase 2 E1b (PROVISIONAL, shadow mode): attribution and the bill price true-up (held units change value,
 * sold units are a diagnostic), legacy matches flagged, POS sale/return/void, product-form stock, import retries, the
 * parts warehouse rule with costing on and off, the BOM command refused, credit note diagnostics kept out of value, and
 * the per-warehouse check. Plan section 12.5.
 */
class StockCostingE1bTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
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
        DB::table('stock_layer_consumptions')->where('created_by', self::COMPANY)->delete();
        $this->set(StockCosting::ENABLED, 'on');
        $this->set(StockCosting::PARTS_WAREHOUSE, '');
        $this->costing = app(StockCosting::class);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function set(string $key, string $value): void
    {
        setSetting($key, $value, self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function row(): object
    {
        return DB::table('stock_costing_products')->where('created_by', self::COMPANY)->where('product_id', self::PRODUCT)->first();
    }

    private function layers(string $type, int $id, ?string $event = null): array
    {
        return DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->where('source_type', $type)->where('source_id', $id)
            ->when($event, fn ($q) => $q->where('event', $event))->orderBy('id')->get()->all();
    }

    /** PO for 10 at 5.00, receipt of $received, then a draft bill for $billed at $price. */
    private function receiptAndBill(float $received, float $billed, float $price): PurchaseInvoice
    {
        $this->set(GoodsReceiptPolicy::ENABLED, 'on');
        $this->set(GrniPosting::INVENTORY_ACCOUNT, (string) ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->value('id'));
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $vendor)->update(['allow_bill_before_receipt' => true]);
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-E1B-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => self::PRODUCT, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $line->save();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line->id => $received], 'receive' => 1])
            ->assertSessionHasNoErrors();
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line->id => $billed], self::COMPANY);
        $total = round($billed * $price, 2);
        $bill->items()->firstOrFail()->forceFill(['unit_price' => $price, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $total])->save();
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => $total, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $total])->save();

        return $bill;
    }

    private function postBill(PurchaseInvoice $bill): void
    {
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertSame('posted', $bill->fresh()->status, (string) session('error'));
    }

    public function test_true_up_splits_held_and_sold_and_revert_and_legacy_match(): void
    {
        $bill = $this->receiptAndBill(6, 6, 5.5);
        $this->assertSame(['6.0000', '30.00'], [$this->row()->known_quantity, $this->row()->known_value]);
        $sale = $this->costing->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 'sales_invoice', 990001, 'item:1:w9', '2026-12-12');
        $this->assertSame(4.0, (float) DB::table('stock_layer_consumptions')->where('out_layer_id', $sale)->sum('quantity'), 'the sale used the receipt layer');

        $this->postBill($bill);
        $held = $this->layers('purchase_invoice', $bill->id, 'true_up');
        $sold = $this->layers('purchase_invoice', $bill->id, 'true_up_sold');
        $this->assertCount(1, $held);
        $this->assertSame(['0.0000', '0.500000', '1.00'], [$held[0]->quantity, $held[0]->unit_cost, $held[0]->value], '2 held units x 0.50');
        $this->assertSame('2.00', $sold[0]->value, '4 sold units x 0.50, diagnostic only');
        $this->assertSame(['2.0000', '11.00'], [$this->row()->known_quantity, $this->row()->known_value], '10.00 left at 5.00 plus the held true-up');

        // Revert: the true-up goes; the sold diagnostic is compensated without touching the value.
        app(InvoiceReversionService::class)->removePurchaseStock(PurchaseInvoice::findOrFail($bill->id));
        $this->assertSame('10.00', $this->row()->known_value);

        // Sale reversed: its units are held again, so a repost of the same matches gives all 6 units to "held".
        $this->costing->reverseSource(self::COMPANY, 'sales_invoice', 990001, '2026-12-13');
        DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->update(['status' => 'active']);
        $this->costing->trueUp(self::COMPANY, $bill->fresh(), [$bill->items()->first()->id => 33.0]);
        $active = DB::table('stock_valuation_layers')->where('source_type', 'purchase_invoice')->where('source_id', $bill->id)->where('event', 'true_up')->whereNull('compensated_at')->first();
        $this->assertSame('3.00', $active->value, 'a repost after the sale was reversed: 6 held units x 0.50');
        $this->assertSame('33.00', $this->row()->known_value, '6 units at 5.00 plus the held true-up');

        // A match without a receipt line (made before receipt lines were linked) is flagged, with no value change.
        DB::table('goods_receipt_bill_matches')->insert(['purchase_invoice_id' => $bill->id, 'purchase_invoice_item_id' => $bill->items()->first()->id,
            'purchase_order_item_id' => DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->value('purchase_order_item_id'),
            'goods_receipt_item_id' => null, 'quantity' => 1, 'status' => 'active', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->costing->trueUp(self::COMPANY, $bill->fresh(), [$bill->items()->first()->id => 33.0]);
        $this->assertCount(1, $this->layers('purchase_invoice', $bill->id, 'true_up_unmatched'));
        $this->assertSame('33.00', $this->row()->known_value);
    }

    public function test_two_receipts_with_sales_between_go_to_bills_in_match_order(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 3, 4.0, 'qa', 1, 'a', '2026-12-01');   // older stock, used first
        $bill = $this->receiptAndBill(5, 5, 6.0);
        $this->costing->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 'sales_invoice', 990002, 'item:1:w9', '2026-12-12'); // 3 old + 1 receipt
        $this->postBill($bill);
        $held = $this->layers('purchase_invoice', $bill->id, 'true_up')[0];
        $this->assertSame('4.00', $held->value, '4 of 5 receipt units still held x 1.00');
        $this->assertSame('1.00', $this->layers('purchase_invoice', $bill->id, 'true_up_sold')[0]->value);
    }

    public function test_pos_sale_return_and_void(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 5.0, 'qa', 1, 'a', '2026-12-01');
        $pos = $this->pos(2);
        app(PosCreateListener::class)->handle(new CreatePos(request(), $pos));
        $item = $pos->items()->first();
        $out = $this->layers('pos', $pos->id)[0];
        $this->assertSame(['item:'.$item->id.':w9', '-2.0000', '-10.00'], [$out->source_line, $out->quantity, $out->value]);

        $return = PosReturn::forceCreate(['return_number' => 'PR-E1B-'.uniqid(), 'return_date' => '2026-12-14', 'warehouse_id' => self::WAREHOUSE, 'original_pos_id' => $pos->id,
            'subtotal' => 0, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 0, 'status' => 'completed', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $return->items()->forceCreate(['product_id' => self::PRODUCT, 'original_pos_item_id' => $item->id, 'original_quantity' => 2, 'return_quantity' => 1, 'unit_price' => 9, 'total_amount' => 9]);
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, 8.0, 'qa', 2, 'a', '2026-12-13');   // the average moves to 6.20
        app(CompletePosReturnListener::class)->handle(new CompletePosReturn($return->fresh()));
        $this->assertSame('5.000000', $this->layers('pos_return', $return->id)[0]->unit_cost, 'back at the cost it left with, not today\'s average');

        try {
            app(PosVoidService::class)->void($pos->fresh(), 'QA');
            $this->fail('a sale with a return must not be voided');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('POS return', $e->getMessage());
        }
        // A void reverses the sale's own layers (the call PosVoidService makes; its journal reversal is tested elsewhere).
        $second = $this->pos(3);
        app(PosCreateListener::class)->handle(new CreatePos(request(), $second));
        $before = $this->row()->known_value;
        $this->assertSame(1, $this->costing->reverseSource(self::COMPANY, 'pos', $second->id, '2026-12-15', 'POS sale voided'));
        $this->assertSame(1, DB::table('stock_valuation_layers')->where('source_type', 'pos')->where('source_id', $second->id)->where('event', 'compensation')->count());
        $this->assertSame(round((float) $before + abs((float) $this->layers('pos', $second->id, 'out')[0]->value), 2), (float) $this->row()->known_value);
    }

    private function pos(float $quantity): Pos
    {
        $pos = Pos::forceCreate(['sale_number' => 'POS-E1B-'.uniqid(), 'warehouse_id' => self::WAREHOUSE, 'pos_date' => '2026-12-12', 'status' => 'completed',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $pos->items()->forceCreate(['product_id' => self::PRODUCT, 'quantity' => $quantity, 'price' => 9, 'subtotal' => 9 * $quantity, 'tax_amount' => 0,
            'total_amount' => 9 * $quantity, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);

        return $pos->fresh();
    }

    public function test_product_stock_import_retry_parts_warehouse_and_bom_command(): void
    {
        $this->post(route('product-service.stock.store'), ['product_id' => self::PRODUCT, 'warehouse_id' => self::WAREHOUSE, 'quantity' => 3])->assertSessionHasNoErrors();
        $layer = DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->where('source_type', 'product_stock')->latest('id')->first();
        $this->assertSame(['3.0000', '3.0000'], [$layer->quantity, $layer->unknown_quantity], 'stock typed in has no real cost');

        // An import sets the quantity: the same target again writes nothing; a changed target writes one delta.
        $product = ProductServiceItem::findOrFail(self::PRODUCT);
        $target = (float) DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->value('quantity');
        $count = DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->count();
        app(StockAdjustmentService::class)->adjust($product, self::WAREHOUSE, 'set', $target, 'Opening stock (import)');
        $this->assertSame($count, DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->count());
        app(StockAdjustmentService::class)->adjust($product, self::WAREHOUSE, 'set', $target + 2, 'Opening stock (import)');
        $this->assertSame($count + 1, DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->count());

        // Parts warehouse: off = today's first-row rule; on = the set warehouse, or the only warehouse holding the part.
        $other = (int) DB::table('warehouses')->insertGetId(['name' => 'QA Parts Store', 'address' => '-', 'city' => '-', 'zip_code' => '-', 'is_active' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('warehouse_stocks')->updateOrInsert(['product_id' => self::PRODUCT, 'warehouse_id' => $other], ['quantity' => 4]);
        try {
            $this->costing->partsStock(self::COMPANY, self::PRODUCT, 1);
            $this->fail('two warehouses hold the part and none is set');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('parts warehouse', $e->getMessage());
        }
        $this->put(route('product-service.stock-counts.costing-switch'), ['enabled' => 1, 'parts_warehouse_id' => $other])->assertSessionHasNoErrors();
        $this->assertSame($other, (int) $this->costing->partsStock(self::COMPANY, self::PRODUCT, 1)->warehouse_id);
        $this->put(route('product-service.stock-counts.costing-switch'), ['enabled' => 1, 'parts_warehouse_id' => 999999])->assertSessionHasErrors('parts_warehouse_id');
        $firstRow = DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('quantity', '>=', 1)->orderBy('id')->value('warehouse_id');
        $this->set(StockCosting::ENABLED, 'off');
        $this->assertSame((int) $firstRow, (int) $this->costing->partsStock(self::COMPANY, self::PRODUCT, 1)->warehouse_id, 'switch off: exactly today\'s rule');

        $this->set(StockCosting::ENABLED, 'on');
        $this->assertSame(1, Artisan::call('bom:opening-stock', ['--company' => self::COMPANY, '--warehouse' => self::WAREHOUSE]));
    }

    public function test_credit_note_diagnostic_and_per_warehouse_report(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, 5.0, 'qa', 1, 'a', '2026-12-01');
        $before = [$this->row()->known_quantity, $this->row()->known_value];
        $id = $this->costing->diagnostic(self::COMPANY, self::PRODUCT, null, 'credit_cogs', 'credit_note', 990003, 'item:1', '2026-12-15', null, null, 'Untraceable');
        $this->assertNotNull($id);
        $this->assertSame($before, [$this->row()->known_quantity, $this->row()->known_value], 'a diagnostic never changes value');
        $this->assertNull($this->costing->diagnostic(self::COMPANY, self::PRODUCT, null, 'in', 'credit_note', 990003, 'item:2', '2026-12-15', 1, 1, null), 'only diagnostic events');

        $data = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'inventory-costing-diagnostics']))->assertOk()->json();
        $summary = collect($data['summary'])->keyBy('label');
        $this->assertSame(1, $summary['Credit note lines without an original cost']['value']);
        $onHand = (float) DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->value('quantity');
        $row = collect($data['rows'])->first(fn ($r) => str_ends_with((string) $r['product'], ': Mobile App Guidebook Design') && str_contains((string) $r['product'], 'Main'));
        $this->assertNotNull($row, 'per-warehouse line');
        $this->assertEqualsWithDelta($onHand - 2, $row['difference'], 0.0001);
    }
}
