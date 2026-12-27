<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\InvoiceReversionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Services\JournalService;
use Workdo\DoubleEntry\Services\FinanceReports\AssetInventoryReports;
use Workdo\Pos\Events\CreatePos;
use Workdo\Pos\Models\Pos;
use Workdo\Pos\Models\PosReturn;
use Workdo\ProductService\Listeners\PosCreateListener;
use Workdo\ProductService\Services\StockCosting;
use Workdo\ProductService\Services\StockCountService;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/**
 * Finance phase 2 E1d (PROVISIONAL): with the cost history authoritative, cost of sales comes from the stored cost of
 * each sale (after the stock and its history are written), Unknown cost stops a posting, POS returns and credit notes
 * reverse stored cost only for stock that came back, the sold true-up is posted once and reversed with the bill, stock
 * counts and the valuation report use the moving average, and the switch is refused until the readiness check passes.
 * With it off, cost of sales and reports are unchanged. Plan section 13.5.
 */
class StockCostingE1dTest extends TestCase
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
        foreach (['stock_layer_consumptions', 'stock_valuation_layers', 'stock_costing_products'] as $table) {
            DB::table($table)->where('created_by', self::COMPANY)->delete();
        }
        DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->update(['quantity' => 10]);
        DB::table('product_service_items')->where('id', self::PRODUCT)->update(['purchase_price' => 7]);
        $this->set(StockCosting::ENABLED, 'on');
        $this->set(StockCosting::AUTHORITATIVE, 'off');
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

    private function authoritative(): void
    {
        $this->set(StockCosting::AUTHORITATIVE, 'on');
        $this->set(StockCosting::AUTHORITATIVE_AT, now()->subDay()->toDateTimeString());
    }

    private function invoice(float $quantity): SalesInvoice
    {
        $base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
        $this->post(route('sales-invoices.store'), [
            'customer_id' => 665, 'type' => 'product', 'warehouse_id' => self::WAREHOUSE,
            'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $base, 'exchange_rate' => 1,
            'items' => [['product_id' => self::PRODUCT, 'quantity' => $quantity, 'unit_price' => 20, 'discount_type' => 'percentage', 'discount_value' => 0, 'tax_percentage' => 0]],
        ])->assertSessionHasNoErrors();

        return SalesInvoice::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
    }

    public function post($uri, array $data = [], array $headers = [])
    {
        session()->forget(['error', 'success']);

        return parent::post($uri, $data, $headers);
    }

    /** [account code, debit, credit] per line of the document's journals of a type. */
    private function lines(string $type, int $id): array
    {
        return JournalEntry::where('created_by', self::COMPANY)->where('reference_type', $type)->where('reference_id', $id)->where('status', 'posted')
            ->with('items')->get()->flatMap(fn ($j) => $j->items->map(fn ($l) => [
                DB::table('chart_of_accounts')->where('id', $l->account_id)->value('account_code'), (float) $l->debit_amount, (float) $l->credit_amount,
            ]))->all();
    }

    public function test_switch_off_keeps_purchase_price_cost_of_sales_and_reports(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 4.0, 'qa', 1, 'a', '2026-12-01');
        $before = app(AssetInventoryReports::class)->inventoryValuation([]);
        $invoice = $this->invoice(3);
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertSame([['5100', 21.0, 0.0], ['1200', 0.0, 21.0]], $this->lines('sales_invoice_cogs', $invoice->id), 'shadow only: 3 x purchase price 7.00');
        $this->assertSame(1, JournalEntry::where('reference_type', 'sales_invoice_cogs')->where('reference_id', $invoice->id)->count());
        $this->assertSame('-12.00', DB::table('stock_valuation_layers')->where('source_type', 'sales_invoice')->where('source_id', $invoice->id)->value('value'), 'history still recorded');
        $after = app(AssetInventoryReports::class)->inventoryValuation([]);
        $this->assertSame($before['notes'], $after['notes'], 'the valuation basis note is unchanged with the switch off');
        $this->assertStringNotContainsString('Cost history', json_encode($after['rows']));
    }

    public function test_cost_of_sales_from_history_once_and_unknown_stops_posting(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 4.0, 'qa', 1, 'a', '2026-12-01');
        $this->authoritative();
        $invoice = $this->invoice(3);
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertSame([['5100', 12.0, 0.0], ['1200', 0.0, 12.0]], $this->lines('sales_invoice_cogs', $invoice->id), '3 x stored cost 4.00, not purchase price 7.00');
        $this->assertSame(1, JournalEntry::where('reference_type', 'sales_invoice_cogs')->where('reference_id', $invoice->id)->count(), 'posted once, by the stock listener');

        // Units of unknown cost: the posting stops and nothing is saved (stock, history, journals).
        DB::table('stock_valuation_layers')->where('created_by', self::COMPANY)->delete();
        DB::table('stock_costing_products')->where('created_by', self::COMPANY)->delete();
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 7, null, 'qa', 2, 'a', '2026-12-02');
        $second = $this->invoice(2);
        $stock = DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->value('quantity');
        $this->post(route('sales-invoices.post', $second));
        $this->assertStringContainsString('no known cost', (string) session('error'));
        $this->assertSame('draft', $second->fresh()->status);
        $this->assertSame($stock, DB::table('warehouse_stocks')->where('product_id', self::PRODUCT)->where('warehouse_id', self::WAREHOUSE)->value('quantity'), 'stock rolled back');
        $this->assertSame(0, DB::table('stock_valuation_layers')->where('source_type', 'sales_invoice')->where('source_id', $second->id)->count());
        $this->assertSame(0, JournalEntry::whereIn('reference_type', ['sales_invoice', 'sales_invoice_cogs'])->where('reference_id', $second->id)->count());
    }

    public function test_pos_sale_and_return_and_credit_note_use_stored_cost(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 10, 5.0, 'qa', 1, 'a', '2026-12-01');
        $this->authoritative();
        $pos = Pos::forceCreate(['sale_number' => 'POS-E1D-'.uniqid(), 'warehouse_id' => self::WAREHOUSE, 'pos_date' => '2026-12-12', 'status' => 'completed',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $pos->items()->forceCreate(['product_id' => self::PRODUCT, 'quantity' => 2, 'price' => 9, 'subtotal' => 18, 'tax_amount' => 0, 'total_amount' => 18,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        app(PosCreateListener::class)->handle(new CreatePos(request(), $pos->fresh()));
        $this->assertSame([['5100', 10.0, 0.0], ['1200', 0.0, 10.0]], $this->lines('pos_sale_cogs', $pos->id), '2 x 5.00 from the history');

        // The average moves; the return still comes back at the cost the sale left with.
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, 8.0, 'qa', 2, 'a', '2026-12-13');
        $return = PosReturn::forceCreate(['return_number' => 'PR-E1D-'.uniqid(), 'return_date' => '2026-12-14', 'warehouse_id' => self::WAREHOUSE, 'original_pos_id' => $pos->id,
            'subtotal' => 0, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 0, 'status' => 'completed', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $return->items()->forceCreate(['product_id' => self::PRODUCT, 'original_pos_item_id' => $pos->items()->first()->id, 'original_quantity' => 2, 'return_quantity' => 1,
            'unit_price' => 9, 'total_amount' => 9]);
        app(JournalService::class)->approvePosReturnCOGSJournal($return->fresh());
        $this->assertSame([['1200', 5.0, 0.0], ['5100', 0.0, 5.0]], $this->lines('pos_return_cogs', $return->id));

        // Credit note: no linked return means no stock came back, so no cost of sales reversal.
        $note = new CreditNote();
        $note->forceFill(['credit_note_number' => 'CN-E1D-'.uniqid(), 'credit_note_date' => '2026-12-15', 'customer_id' => 665, 'status' => 'draft', 'reason' => 'QA E1d',
            'subtotal' => 9, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 9, 'balance_amount' => 9, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $note->id = 990000 + random_int(1, 9999);
        $this->assertNull(app(JournalService::class)->createCreditNoteCOGSJournal($note));
        // With a linked return whose stock came back, the reversal is that stock's stored cost.
        $note->return_id = 991001;
        try {
            app(JournalService::class)->createCreditNoteCOGSJournal($note);
            $this->fail('a return with no stock history must stop the approval');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Complete the return', $e->getMessage());
        }
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 1, 6.25, 'sales_return', 991001, 'item:1', '2026-12-15');
        app(JournalService::class)->createCreditNoteCOGSJournal($note);
        $this->assertSame([['1200', 6.25, 0.0], ['5100', 0.0, 6.25]], $this->lines('credit_note_cogs', $note->id));
    }

    public function test_sold_true_up_is_posted_once_and_reversed_with_the_bill(): void
    {
        $this->authoritative();
        $bill = $this->receiptAndBill(6, 6, 5.5);
        $this->costing->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 'sales_invoice', 990001, 'item:1:w9', '2026-12-12');
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertSame('posted', $bill->fresh()->status, (string) session('error'));
        $this->assertSame([['5100', 2.0, 0.0], ['1200', 0.0, 2.0]], $this->lines('purchase_invoice_true_up', $bill->id), '4 sold units x 0.50');
        $this->assertSame('1.00', DB::table('stock_valuation_layers')->where('source_type', 'purchase_invoice')->where('source_id', $bill->id)->where('event', 'true_up')->value('value'),
            'the 2 held units are re-costed in the history');
        $this->costing->trueUp(self::COMPANY, $bill->fresh(), app(JournalService::class)->purchaseLineValues($bill->fresh()));
        $this->assertSame(1, JournalEntry::where('reference_type', 'purchase_invoice_true_up')->where('reference_id', $bill->id)->where('status', 'posted')->count(), 'once');

        app(InvoiceReversionService::class)->purchase(PurchaseInvoice::findOrFail($bill->id), 'QA E1d');
        $this->assertSame(0, JournalEntry::where('reference_type', 'purchase_invoice_true_up')->where('reference_id', $bill->id)->where('status', 'posted')->count(),
            'reversed with the bill');
    }

    public function test_sales_before_activation_stay_diagnostic(): void
    {
        $this->set(StockCosting::AUTHORITATIVE, 'on');
        $this->set(StockCosting::AUTHORITATIVE_AT, now()->addDay()->toDateTimeString());   // the sale below happened "before" it
        $bill = $this->receiptAndBill(6, 6, 5.5);
        $this->costing->out(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 'sales_invoice', 990002, 'item:1:w9', '2026-12-12');
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertSame('posted', $bill->fresh()->status, (string) session('error'));
        $this->assertSame(0, JournalEntry::where('reference_type', 'purchase_invoice_true_up')->where('reference_id', $bill->id)->count());
        $this->assertSame('2.00', DB::table('stock_valuation_layers')->where('source_type', 'purchase_invoice')->where('source_id', $bill->id)->where('event', 'true_up_sold')->value('value'));
    }

    public function test_stock_count_and_valuation_use_the_average_and_the_switch_needs_readiness(): void
    {
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 4.0, 'qa', 1, 'a', '2026-12-01');
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 4, 6.0, 'qa', 2, 'a', '2026-12-02');
        $this->assertSame(7.0, app(StockCountService::class)->unitCost(self::PRODUCT, 'purchase_price', self::COMPANY), 'off: purchase price');
        $this->authoritative();
        $this->assertSame(5.0, app(StockCountService::class)->unitCost(self::PRODUCT, 'purchase_price', self::COMPANY), 'on: the moving average');
        $report = app(AssetInventoryReports::class)->inventoryValuation([]);
        $row = collect($report['rows'])->firstWhere('quantity', 10.0);
        $this->assertSame([5.0, 50.0], [$row['unit_cost'], $row['value']]);
        $this->assertSame('Cost history (average)', $row['basis']);

        // Unknown units label the row and the total as incomplete, never a silent 0.
        $this->costing->in(self::COMPANY, self::PRODUCT, self::WAREHOUSE, 2, null, 'qa', 3, 'a', '2026-12-03');
        $report = app(AssetInventoryReports::class)->inventoryValuation([]);
        $this->assertStringContainsString('Unknown', collect($report['rows'])->firstWhere('quantity', 10.0)['basis']);
        $this->assertStringContainsString('Incomplete', implode(' ', $report['notes']));

        // Switching on is refused until every readiness check passes (no approved opening snapshot here).
        $this->set(StockCosting::AUTHORITATIVE, 'off');
        $this->put(route('product-service.stock-counts.costing-authoritative'), ['authoritative' => 1]);
        $this->assertStringContainsString('not ready', (string) session('error'));
        $this->assertFalse(StockCosting::authoritative(self::COMPANY));
        // Switching off is allowed; switching the history off also stops it driving cost of sales.
        $this->authoritative();
        $this->put(route('product-service.stock-counts.costing-switch'), ['enabled' => 0])->assertSessionHasNoErrors();
        $this->assertSame('off', company_setting(StockCosting::AUTHORITATIVE, self::COMPANY));
    }

    private function receiptAndBill(float $received, float $billed, float $price): PurchaseInvoice
    {
        $this->set(GoodsReceiptPolicy::ENABLED, 'on');
        $this->set(GrniPosting::INVENTORY_ACCOUNT, (string) ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->value('id'));
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $vendor)->update(['allow_bill_before_receipt' => true]);
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-E1D-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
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
}
