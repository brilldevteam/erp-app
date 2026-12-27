<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\ChartOfAccount;
use Workdo\Account\Models\JournalEntry;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;

/**
 * Shakir Part C stage C2 (PROVISIONAL): goods receipts move stock and post GRNI; bills linked to the order clear it.
 * Every case checks the journal lines, the stock and the GRNI subledger against the GL.
 */
class GrniPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;   // Brill stock product "Mobile App Guidebook Design"
    private const WAREHOUSE = 9;    // Brill Main Warehouse

    private ChartOfAccount $grni;
    private ChartOfAccount $variance;
    private ChartOfAccount $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $expense = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        $this->grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2199', 'account_name' => 'QA GRNI', 'current_balance' => 0]);
        $this->grni->save();
        $this->variance = $expense->replicate(['current_balance'])->fill(['account_code' => '5199', 'account_name' => 'QA Price Variance', 'current_balance' => 0]);
        $this->variance->save();
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->settings(['on', 'on', $this->grni->id, $this->inventory->id, $this->variance->id]);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function settings(array $values): void
    {
        foreach ([GoodsReceiptPolicy::ENABLED, GrniPosting::POSTING, GrniPosting::GRNI_ACCOUNT, GrniPosting::INVENTORY_ACCOUNT, GrniPosting::VARIANCE_ACCOUNT] as $i => $key) {
            setSetting($key, (string) $values[$i], self::COMPANY);
        }
    }

    /** Issued order: 10 of the stock product at 5.00 and 2 of a typed line (no product) at 50.00. */
    private function order(float $rate = 1, string $currency = 'QAR'): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-GRNI-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => $currency, 'exchange_rate' => $rate, 'order_status' => 'issued', 'subtotal' => 150, 'total_amount' => 150,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $stock = $order->items()->make()->forceFill(['product_id' => self::PRODUCT, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $stock->save();
        $typed = $order->items()->make()->forceFill(['product_id' => null, 'item_name' => 'Installation', 'quantity' => 2, 'unit_price' => 50, 'subtotal' => 100,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 100, 'line_order' => 2]);
        $typed->save();

        return [$order, $stock->id, $typed->id];
    }

    private function receive(PurchaseOrder $order, array $quantities, array $extra = [])
    {
        return $this->post(route('goods-receipts.store', $order), $extra + ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => $quantities, 'receive' => 1]);
    }

    private function latest(PurchaseOrder $order, string $type = 'receipt'): GoodsReceipt
    {
        return GoodsReceipt::where('purchase_order_id', $order->id)->where('type', $type)->latest('id')->firstOrFail();
    }

    /** A draft bill from the order, then priced as the vendor billed it; posted on the real route. */
    private function bill(PurchaseOrder $order, array $quantities, ?float $price = null, float $taxRate = 0, float $billRate = 1): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), $quantities, self::COMPANY);
        $item = $bill->items()->where('product_id', self::PRODUCT)->firstOrFail();
        $unit = $price ?? (float) $item->unit_price;
        $net = round((float) $item->quantity * $unit, 2);
        $tax = round($net * $taxRate, 2);
        $item->forceFill(['unit_price' => $unit, 'discount_amount' => 0, 'tax_amount' => $tax, 'total_amount' => $net + $tax])->save();
        $others = $bill->items()->where('id', '!=', $item->id)->get();
        $subtotal = $net + $others->sum(fn ($line) => (float) $line->quantity * (float) $line->unit_price);
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => $subtotal, 'discount_amount' => 0,
            'tax_amount' => $tax, 'total_amount' => $subtotal + $tax, 'exchange_rate' => $billRate])->save();
        foreach ($others as $line) {
            $line->forceFill(['account_id' => ChartOfAccount::billAccountOptions(self::COMPANY)->first(fn ($a) => str_starts_with($a->account_code, '5'))->id])->save();
        }
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertSame('posted', $bill->fresh()->status);

        return $bill->fresh();
    }

    private function stock(): float
    {
        return (float) DB::table('warehouse_stocks')->where('warehouse_id', self::WAREHOUSE)->where('product_id', self::PRODUCT)->sum('quantity');
    }

    private function gl(ChartOfAccount $account): float
    {
        return round((float) DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('j.created_by', self::COMPANY)->where('j.status', 'posted')->where('i.account_id', $account->id)
            ->sum(DB::raw('i.credit_amount - i.debit_amount')), 2);
    }

    /** Lines of a journal as "code D|C amount", sorted, for exact comparison. */
    private function lines(?int $journalId): array
    {
        return DB::table('journal_entry_items as i')->join('chart_of_accounts as a', 'a.id', '=', 'i.account_id')->where('i.journal_entry_id', $journalId)
            ->get(['a.account_code', 'i.debit_amount', 'i.credit_amount'])
            ->map(fn ($l) => $l->account_code.' '.((float) $l->debit_amount > 0 ? 'D '.number_format((float) $l->debit_amount, 2, '.', '') : 'C '.number_format((float) $l->credit_amount, 2, '.', '')))
            ->sort()->values()->all();
    }

    private function billJournal(PurchaseInvoice $bill): ?int
    {
        return JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->where('status', 'posted')->value('id');
    }

    /** The GRNI account in the GL equals the open receipts not yet billed (the subledger). */
    private function assertGrniReconciles(PurchaseOrder $order): void
    {
        $open = app(GrniPosting::class)->openByLine($order->items()->pluck('id')->all());
        $this->assertEquals(round(array_sum(array_column($open, 'value')), 2), $this->gl($this->grni), 'GRNI GL = open receipts');
    }

    public function test_receipt_posts_stock_and_grni_and_matches_its_preview(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $before = $this->stock();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$stockLine => 6, $typedLine => 1]]);
        $draft = $this->latest($order);
        $preview = app(GrniPosting::class)->previewReceipt($draft);
        $this->assertSame([[1200, 30.0, 0.0], [2199, 0.0, 30.0]], array_map(fn ($l) => [(int) $l['account'], $l['debit'], $l['credit']], $preview['lines']));
        $this->assertEquals($before, $this->stock(), 'a draft moves nothing');

        $this->post(route('goods-receipts.receive', $draft))->assertSessionHasNoErrors();
        $receipt = $draft->fresh();
        $this->assertSame('posted', $receipt->posting_mode);
        $this->assertSame(['1200 D 30.00', '2199 C 30.00'], $this->lines($receipt->journal_entry_id));
        $this->assertEquals($before + 6, $this->stock(), 'only the stock line moves stock');
        $this->assertGrniReconciles($order);
        $this->assertEquals([6.0, 0.0], $receipt->items->pluck('valued_quantity')->map(fn ($v) => (float) $v)->all(), 'the typed line is not valued');
    }

    public function test_partial_bill_with_price_difference_and_tax_clears_grni(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 6]);
        $stock = $this->stock();
        $bill = $this->bill($order, [$stockLine => 4], 5.5, 0.05);
        // 4 x 5.50 = 22.00: GRNI 4 x 5.00 = 20.00, variance 2.00, tax 1.10, A/P 23.10. No stock added.
        $this->assertSame(['1500 D 1.10', '2000 C 23.10', '2199 D 20.00', '5199 D 2.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($stock, $this->stock(), 'received goods are not stocked twice');
        $this->assertEquals(10.0, $this->gl($this->grni), '2 received not billed = 10.00');
        $this->assertGrniReconciles($order);
    }

    public function test_bill_cheaper_than_receipt_credits_the_variance(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 4]);
        $bill = $this->bill($order, [$stockLine => 4], 4.5);
        $this->assertSame(['2000 C 18.00', '2199 D 20.00', '5199 C 2.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals(0.0, $this->gl($this->grni));
    }

    public function test_billed_more_than_received_then_received_later_is_not_stocked_twice(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 6]);
        $bill = $this->bill($order, [$stockLine => 8]);
        // 6 clear GRNI (30.00); the 2 not received post to Inventory as before and are stocked by the bill.
        $this->assertSame(['1200 D 10.00', '2000 C 40.00', '2199 D 30.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 8, $this->stock());

        $this->receive($order, [$stockLine => 4], ['receipt_date' => '2026-12-20']);
        $late = $this->latest($order);
        // Of the 4 that arrive, 2 were stocked by the bill already: only 2 are valued and stocked.
        $this->assertEquals(2.0, (float) $late->items->first()->valued_quantity);
        $this->assertSame(['1200 D 10.00', '2199 C 10.00'], $this->lines($late->journal_entry_id));
        $this->assertEquals($start + 10, $this->stock(), 'stock ends at the ordered 10');
        $this->assertGrniReconciles($order);
    }

    public function test_return_and_cancellations_reverse_stock_and_journal(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 6]);
        $receipt = $this->latest($order);
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])->assertSessionHasNoErrors();
        $return = $this->latest($order, 'return');
        $this->assertSame(['1200 C 10.00', '2199 D 10.00'], $this->lines($return->journal_entry_id));
        $this->assertEquals($start + 4, $this->stock());
        $this->assertGrniReconciles($order);

        $this->post(route('goods-receipts.cancel', $return), ['reason' => 'Vendor kept them'])->assertSessionHasNoErrors();
        $this->assertEquals($start + 6, $this->stock(), 'cancelling the return brings the goods back');
        $this->assertSame('reversed', JournalEntry::find($return->journal_entry_id)->status);
        $this->assertEquals(30.0, $this->gl($this->grni));

        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $this->assertEquals($start, $this->stock());
        $this->assertEquals(0.0, $this->gl($this->grni));
        $this->assertSame('reversed', JournalEntry::find($receipt->journal_entry_id)->status);
    }

    public function test_billed_receipt_cannot_be_cancelled_until_the_bill_is_reverted(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 5]);
        $receipt = $this->latest($order);
        $bill = $this->bill($order, [$stockLine => 5]);

        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'x'])->assertSessionHasErrors('status');
        $this->assertSame('received', $receipt->fresh()->status);

        $this->post(route('purchase-invoices.revert-to-draft', $bill), ['reason' => 'Wrong price'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $bill->fresh()->status);
        $this->assertEquals($start + 5, $this->stock(), 'reverting the bill keeps the received stock');
        $this->assertEquals(25.0, $this->gl($this->grni), 'GRNI is open again');
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->count());

        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Goods rejected'])->assertSessionHasNoErrors();
        $this->assertEquals($start, $this->stock());
        $this->assertEquals(0.0, $this->gl($this->grni));
    }

    public function test_a_failure_leaves_neither_stock_nor_journal(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();

        // Missing variance account: the receive is refused and nothing is saved, not even the draft.
        setSetting(GrniPosting::VARIANCE_ACCOUNT, '', self::COMPANY);
        $this->receive($order, [$stockLine => 3])->assertSessionHasErrors('accounts');
        $this->assertSame(0, GoodsReceipt::where('purchase_order_id', $order->id)->count());
        $this->assertEquals($start, $this->stock());
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count());

        // Stock already used: the return is refused, no journal, the stock is untouched.
        setSetting(GrniPosting::VARIANCE_ACCOUNT, (string) $this->variance->id, self::COMPANY);
        $this->receive($order, [$stockLine => 3]);
        $receipt = $this->latest($order);
        DB::table('warehouse_stocks')->where('warehouse_id', self::WAREHOUSE)->where('product_id', self::PRODUCT)->update(['quantity' => 1]);
        $count = JournalEntry::where('created_by', self::COMPANY)->count();
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])
            ->assertSessionHasErrors('stock');
        $this->assertEquals(1.0, $this->stock());
        $this->assertSame($count, JournalEntry::where('created_by', self::COMPANY)->count());
        $this->assertSame(0, GoodsReceipt::where('purchase_order_id', $order->id)->where('type', 'return')->count());
    }

    public function test_duplicate_request_and_closed_month_post_once_or_not_at_all(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $token = 'grni-'.uniqid();
        $this->receive($order, [$stockLine => 2], ['request_token' => $token]);
        $this->receive($order, [$stockLine => 2], ['request_token' => $token]);
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order->id)->count());
        $this->assertSame(1, JournalEntry::where('reference_type', 'goods_receipt')->whereIn('reference_id', GoodsReceipt::where('purchase_order_id', $order->id)->pluck('id'))->count());
        $this->assertEquals($start + 2, $this->stock());

        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_through' => '2026-12-31']);
        $this->receive($order, [$stockLine => 1])->assertSessionHas('error');
        $this->assertEquals($start + 2, $this->stock(), 'a closed month moves no stock');
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order->id)->count());
        $this->post(route('goods-receipts.cancel', $this->latest($order)), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertEquals($start + 2, $this->stock());
    }

    public function test_foreign_order_is_valued_at_the_order_rate_and_bill_rate_difference_goes_to_variance(): void
    {
        [$order, $stockLine] = $this->order(3.64, 'USD');
        $this->receive($order, [$stockLine => 2]);
        // 2 x 5.00 USD x 3.64 = 36.40
        $this->assertSame(['1200 D 36.40', '2199 C 36.40'], $this->lines($this->latest($order)->journal_entry_id));
        $bill = $this->bill($order, [$stockLine => 2], 5, 0, 3.65);
        // Bill 10.00 USD x 3.65 = 36.50: GRNI 36.40, variance 0.10.
        $this->assertSame(['2000 C 36.50', '2199 D 36.40', '5199 D 0.10'], $this->lines($this->billJournal($bill)));
    }

    public function test_with_posting_off_receipts_record_quantities_and_bills_post_as_before(): void
    {
        $this->settings(['on', 'off', $this->grni->id, $this->inventory->id, $this->variance->id]);
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 4]);
        $receipt = $this->latest($order);
        $this->assertSame(['quantity', null], [$receipt->posting_mode, $receipt->journal_entry_id]);
        $this->assertEquals($start, $this->stock());

        $bill = $this->bill($order, [$stockLine => 4]);
        $this->assertSame(['1200 D 20.00', '2000 C 20.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 4, $this->stock());
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_an_order_bill_without_receipts_posts_as_before_when_posting_is_on(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $bill = $this->bill($order, [$stockLine => 4]);
        $this->assertSame(['1200 D 20.00', '2000 C 20.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 4, $this->stock());
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_grni_report_matches_the_gl_on_screen_print_and_excel(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 6]);
        $this->bill($order, [$stockLine => 4], 5.5);
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'grni-reconciliation']))->assertOk()->json();
        $row = collect($report['rows'])->firstWhere('po', $order->purchase_order_number);
        $this->assertEquals([6, 4, 2, 10], [$row['received'], $row['billed'], $row['open_qty'], $row['open_value']]);
        $summary = collect($report['summary'])->pluck('value', 'label');
        $this->assertEquals($this->gl($this->grni), $summary->first(fn ($v, $k) => str_starts_with($k, 'GL balance')));
        $this->assertEquals(0.0, (float) $summary['Difference'], 'subledger = GL');

        $print = $this->get(route('double-entry.reports.finance.print', ['report' => 'grni-reconciliation']))->assertOk()->getContent();
        $this->assertStringContainsString($order->purchase_order_number, $print);
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'grni-reconciliation']))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $excelRow = collect($sheet)->first(fn ($cells) => in_array($order->purchase_order_number, $cells, true));
        $this->assertNotNull($excelRow);
        $this->assertEquals([6, 4, 2, 10], array_map('floatval', array_slice($excelRow, 3, 4)));

        // Another company sees none of these lines.
        $other = User::findOrFail(4);
        $this->actingAs($other)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($other->security_version ?? 1))]);
        $theirs = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'grni-reconciliation']))->assertOk()->json();
        $this->assertNull(collect($theirs['rows'])->firstWhere('po', $order->purchase_order_number));
    }

    public function test_settings_page_validates_and_saves_and_only_the_company_may_change_it(): void
    {
        $this->get(route('goods-receipts.settings'))->assertOk();
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'posting' => true, 'grni_account_id' => $this->grni->id,
            'inventory_account_id' => $this->grni->id, 'variance_account_id' => $this->variance->id])->assertSessionHasErrors('inventory_account_id');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => false, 'posting' => true, 'grni_account_id' => $this->grni->id,
            'inventory_account_id' => $this->inventory->id, 'variance_account_id' => $this->variance->id])->assertSessionHasErrors('posting');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'posting' => true, 'grni_account_id' => $this->inventory->id,
            'inventory_account_id' => $this->grni->id, 'variance_account_id' => $this->variance->id])->assertSessionHasErrors('grni_account_id');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'posting' => false])->assertSessionHasNoErrors();
        $this->assertFalse(GrniPosting::enabled(self::COMPANY));
        $this->assertSame('off', company_setting(GrniPosting::POSTING, self::COMPANY));

        $staffId = DB::table('users')->insertGetId(['name' => 'GRNI Staff', 'email' => 'grni-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => 1]);
        $this->get(route('goods-receipts.settings'))->assertForbidden();
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'posting' => true])->assertForbidden();
    }
}
