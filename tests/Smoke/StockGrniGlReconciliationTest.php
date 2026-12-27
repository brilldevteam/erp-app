<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\JournalEntryItem;
use Workdo\ProductService\Models\ProductServiceItem;
use Workdo\ProductService\Services\StockAdjustmentService;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/**
 * Shakir Part C stage C5 (PROVISIONAL): goods receipts write Stock Movements history (never a second stock
 * change), and the Stock, GRNI and GL Reconciliation report shows the differences and their known causes.
 * Finance phase 2 D1a: receipts post no journal, so received goods not yet billed are a known cause of the
 * inventory difference, and the GRNI account is shown but not compared.
 * Each case uses a new stock product, so its stock value is exactly quantity x receipt cost.
 */
class StockGrniGlReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const WAREHOUSE = 9;
    private const REPORT = 'stock-grni-gl-reconciliation';

    private ChartOfAccount $grni;
    private ChartOfAccount $variance;
    private ChartOfAccount $inventory;
    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(self::COMPANY);
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $expense = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        $this->grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2199', 'account_name' => 'QA GRNI', 'current_balance' => 0]);
        $this->grni->save();
        $this->variance = $expense->replicate(['current_balance'])->fill(['account_code' => '5199', 'account_name' => 'QA Price Variance', 'current_balance' => 0]);
        $this->variance->save();
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->settings('on');
        $product = ProductServiceItem::findOrFail(1287)->replicate();
        $product->forceFill(['name' => 'QA C5 item', 'sku' => 'QA-C5-'.uniqid(), 'purchase_price' => 5])->save();
        $this->product = $product->id;
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(int $id): void
    {
        $user = User::findOrFail($id);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function settings(string $enabled): void
    {
        $values = [GoodsReceiptPolicy::ENABLED => $enabled, GrniPosting::GRNI_ACCOUNT => $this->grni->id, GrniPosting::INVENTORY_ACCOUNT => $this->inventory->id];
        foreach ($values as $key => $value) {
            setSetting($key, (string) $value, self::COMPANY);
        }
        Cache::forget('company_settings_'.self::COMPANY);
    }

    /** Issued order: 10 of the test product at 5.00. */
    private function order(): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-C5-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => $this->product, 'item_name' => 'QA C5 item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $line->save();

        return [$order, $line->id];
    }

    private function receive(PurchaseOrder $order, int $line, float $quantity): GoodsReceipt
    {
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line => $quantity], 'receive' => 1])
            ->assertSessionHasNoErrors();

        return GoodsReceipt::where('purchase_order_id', $order->id)->where('type', 'receipt')->latest('id')->firstOrFail();
    }

    private function bill(PurchaseOrder $order, int $line, float $quantity): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line => $quantity], self::COMPANY);
        $bill->forceFill(['invoice_date' => '2026-12-09', 'due_date' => '2027-01-09', 'warehouse_id' => self::WAREHOUSE])->save();
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));

        return $bill->fresh();
    }

    private function stock(): float
    {
        return (float) DB::table('warehouse_stocks')->where('warehouse_id', self::WAREHOUSE)->where('product_id', $this->product)->sum('quantity');
    }

    /** "type quantity reason notes" for every movement of the test product, oldest first. */
    private function movements(): array
    {
        return DB::table('stock_movements')->where('product_id', $this->product)->orderBy('id')
            ->get(['movement_type', 'quantity', 'reason', 'notes', 'reference_type', 'reference_id', 'unit_cost'])
            ->map(fn ($m) => $m->movement_type.' '.rtrim(rtrim(number_format((float) $m->quantity, 4, '.', ''), '0'), '.').' '.$m->reason)->all();
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => self::REPORT]))->assertOk()->json();
    }

    private function row(array $data, string $check): array
    {
        return collect($data['rows'])->first(fn ($row) => str_starts_with($row['check'], $check)) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_partial_receipts_write_history_once_and_stock_moves_once(): void
    {
        $before = $this->report();
        [$order, $line] = $this->order();
        $first = $this->receive($order, $line, 6);
        $second = $this->receive($order, $line, 4);

        $this->assertEquals(10.0, $this->stock(), 'stock moved once per receipt, not again for its history row');
        $this->assertSame(['goods_receipt 6 Goods receipt', 'goods_receipt 4 Goods receipt'], $this->movements());
        $this->assertEquals(10.0, (float) DB::table('stock_movements')->where('product_id', $this->product)->sum('quantity'), 'history adds up to the stock change');
        $rows = DB::table('stock_movements')->where('product_id', $this->product)->orderBy('id')->get();
        $this->assertSame([$first->id, $second->id], $rows->pluck('reference_id')->map(fn ($v) => (int) $v)->all());
        $this->assertSame([$first->receipt_number, $second->receipt_number], $rows->pluck('notes')->all());
        $this->assertEquals([5.0, 5.0], $rows->pluck('unit_cost')->map(fn ($v) => (float) $v)->all());

        $after = $this->report();
        $this->assertEquals(50.0, round($this->summary($after, 'Inventory difference') - $this->summary($before, 'Inventory difference'), 2), 'stock rose by 50.00, the GL waits for the bill');
        $this->assertEquals(50.0, round($this->row($after, 'Known cause: goods received')['difference'] - $this->row($before, 'Known cause: goods received')['difference'], 2));
        $this->assertEquals($this->summary($before, 'Inventory difference not explained'), $this->summary($after, 'Inventory difference not explained'));
        $this->assertEquals(50.0, $this->row($after, 'GRNI')['subledger'] - (float) ($this->row($before, 'GRNI')['subledger'] ?? 0));
        $this->assertEquals(0, $this->summary($after, 'Receipt lines missing history'));
    }

    public function test_a_bill_before_the_receipt_keeps_one_stock_change_per_unit(): void
    {
        $this->allowBillBeforeReceipt();
        $before = $this->report();
        [$order, $line] = $this->order();
        $this->bill($order, $line, 4);
        $this->assertEquals(4.0, $this->stock(), 'the bill stocked its 4');
        $this->assertSame([], $this->movements(), 'bills write no history row (unchanged behaviour)');

        $this->receive($order, $line, 10);
        $this->assertEquals(10.0, $this->stock(), 'the receipt adds only the 6 the bill did not stock');
        $this->assertSame(['goods_receipt 6 Goods receipt'], $this->movements(), 'history shows the 6 the receipt moved, not the 10 received');

        $after = $this->report();
        $this->assertEquals(30.0, round($this->row($after, 'Known cause: goods received')['difference'] - $this->row($before, 'Known cause: goods received')['difference'], 2), 'the 6 received are not billed');
        $this->assertEquals($this->summary($before, 'Inventory difference not explained'), $this->summary($after, 'Inventory difference not explained'));
        $this->assertEquals(0, $this->summary($after, 'Receipt lines missing history'));
    }

    public function test_returns_and_cancellations_stay_traceable(): void
    {
        $before = $this->report();
        [$order, $line] = $this->order();
        $receipt = $this->receive($order, $line, 6);
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])
            ->assertSessionHasNoErrors();
        $return = GoodsReceipt::where('purchase_order_id', $order->id)->where('type', 'return')->latest('id')->firstOrFail();
        $this->assertEquals(4.0, $this->stock());

        $this->post(route('goods-receipts.cancel', $return), ['reason' => 'Vendor kept them'])->assertSessionHasNoErrors();
        $this->assertEquals(6.0, $this->stock());
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $this->assertEquals(0.0, $this->stock());

        $this->assertSame([
            'goods_receipt 6 Goods receipt',
            'goods_return -2 Goods return',
            'goods_return 2 Return cancelled',
            'goods_receipt -6 Receipt cancelled',
        ], $this->movements());
        $rows = DB::table('stock_movements')->where('product_id', $this->product)->orderBy('id')->get();
        $this->assertSame([$receipt->id, $return->id, $return->id, $receipt->id], $rows->pluck('reference_id')->map(fn ($v) => (int) $v)->all());
        $this->assertStringContainsString('Vendor kept them', $rows[2]->notes);
        $this->assertStringContainsString('Wrong order', $rows[3]->notes);
        $this->assertEquals(0.0, (float) $rows->sum('quantity'), 'history adds up to the stock change');
        $this->assertEquals($this->summary($before, 'Inventory difference not explained'), $this->summary($this->report(), 'Inventory difference not explained'));
    }

    public function test_goods_receipts_off_writes_no_history_and_moves_no_stock(): void
    {
        $this->settings('off');
        [$order, $line] = $this->order();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line => 6], 'receive' => 1])
            ->assertForbidden();
        $this->assertEquals(0.0, $this->stock());
        $this->assertSame([], $this->movements());
        $this->assertEquals(0, $this->summary($this->report(), 'Receipt lines missing history'));
    }

    public function test_the_report_shows_each_kind_of_difference(): void
    {
        [$order, $line] = $this->order();
        $receipt = $this->receive($order, $line, 6);
        $base = $this->report();
        $baseUnexplained = $this->summary($base, 'Inventory difference not explained');
        $baseKnown = (float) $this->row($base, 'Known cause')['difference'];

        // A manual adjustment: stock up 2 at 5.00, no journal. Explained, not unexplained.
        app(StockAdjustmentService::class)->adjust(ProductServiceItem::findOrFail($this->product), self::WAREHOUSE, 'increase', 2, 'Stock count correction', null, '2026-12-12');
        $data = $this->report();
        $this->assertEquals($baseKnown + 10, $this->row($data, 'Known cause')['difference']);
        $this->assertEquals($baseUnexplained, $this->summary($data, 'Inventory difference not explained'));

        // A journal to the GRNI account by hand: shown on the GRNI line, and it is no known cause, so "not explained" moves.
        $grniGl = (float) $this->row($data, 'GRNI')['gl'];
        $journal = JournalEntry::create(['journal_date' => '2026-12-12', 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0, 'description' => 'QA C5 manual GRNI', 'total_debit' => 7, 'total_credit' => 7, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'foreign_amount' => 7, 'base_amount' => 7,
            'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $this->variance->id, 'description' => 'QA', 'debit_amount' => 7, 'credit_amount' => 0, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        JournalEntryItem::create(['journal_entry_id' => $journal->id, 'account_id' => $this->grni->id, 'description' => 'QA', 'debit_amount' => 0, 'credit_amount' => 7, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $data = $this->report();
        $this->assertEquals(7.0, round($this->row($data, 'GRNI')['gl'] - $grniGl, 2));
        $this->assertEquals(7.0, round($this->summary($data, 'Inventory difference not explained') - $baseUnexplained, 2));

        // A receipt that moved stock but has no history row (as receipts posted before C5 would).
        DB::table('stock_movements')->where('reference_type', 'goods_receipt')->where('reference_id', $receipt->id)->delete();
        $data = $this->report();
        $this->assertEquals(1, $this->summary($data, 'Receipt lines missing history'));
        $this->assertStringContainsString($receipt->receipt_number, $this->row($data, 'Goods receipt lines')['detail']);

        // Print and Excel carry the same figures.
        $this->get(route('double-entry.reports.finance.print', ['report' => self::REPORT]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('DoubleEntry/Reports/Print/FinanceReport', false)
                ->where('report.summary', fn ($summary) => collect($summary)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => self::REPORT]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $grniRow = $sheet->first(fn ($r) => str_starts_with((string) $r[0], 'GRNI: received not billed'));
        $this->assertEquals([$this->row($data, 'GRNI')['subledger'], $this->row($data, 'GRNI')['gl']], [$grniRow[1], $grniRow[2]]);
        $this->assertEmpty($grniRow[3], 'GRNI is shown, not compared');
        $historyRow = $sheet->first(fn ($r) => str_starts_with((string) $r[0], 'Goods receipt lines'));
        $this->assertEquals(1, $historyRow[4]);
        $this->assertDatabaseHas('journal_entries', ['id' => $journal->id, 'status' => 'posted']);
    }

    /**
     * Pins the QAR 50 found in the C5 browser check (documented in the plan, not corrected yet): stock
     * value uses the latest recorded cost for every unit, so a receipt revalues older units that had no
     * cost. No journal moves with it, so the difference shows as "not explained".
     */
    public function test_a_receipt_cost_revalues_older_units_without_cost(): void
    {
        DB::table('product_service_items')->where('id', $this->product)->update(['purchase_price' => 0]);
        app(StockAdjustmentService::class)->adjust(ProductServiceItem::findOrFail($this->product), self::WAREHOUSE, 'increase', 10, 'Stock count correction', null, '2026-12-09');
        $before = $this->report();

        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $after = $this->report();

        $this->assertEquals(16.0, $this->stock());
        $this->assertEquals(80.0 - 0.0, $this->row($after, 'Inventory')['subledger'] - $this->row($before, 'Inventory')['subledger'], 'all 16 units are now valued at 5.00');
        $this->assertEquals(0.0, $this->row($after, 'Inventory')['gl'] - $this->row($before, 'Inventory')['gl'], 'a receipt posts no journal');
        $this->assertEquals(30.0, round($this->row($after, 'Known cause: goods received')['difference'] - $this->row($before, 'Known cause: goods received')['difference'], 2));
        $this->assertEquals(50.0, round($this->summary($after, 'Inventory difference not explained') - $this->summary($before, 'Inventory difference not explained'), 2),
            'the 10 older units revalued at 5.00 = 50.00, with no journal');
    }

    public function test_other_companies_see_neither_the_history_nor_the_report_figures(): void
    {
        [$order, $line] = $this->order();
        $receipt = $this->receive($order, $line, 6);
        $range = ['date_from' => '2026-12-01', 'date_to' => '2026-12-31', 'type' => 'goods_receipt'];
        $this->get(route('product-service.stock.movements', $range))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('movements.data', fn ($rows) => collect($rows)->contains('notes', $receipt->receipt_number))
                ->where('summary.receipts', fn ($n) => $n >= 1));

        $this->login(self::OTHER);
        $this->get(route('product-service.stock.movements', $range))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('movements.data', fn ($rows) => !collect($rows)->contains('notes', $receipt->receipt_number)));
        $data = $this->report();
        $this->assertStringNotContainsString($receipt->receipt_number, json_encode($data));
        $this->assertStringNotContainsString('QA GRNI', json_encode($data));
    }

    /** D1b: lets the test vendor bill stocked goods before they are received. */
    private function allowBillBeforeReceipt(): void
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $vendor)->update(['allow_bill_before_receipt' => true]);
    }
}
