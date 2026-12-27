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
 * Finance phase 2 D1a (PROVISIONAL, replaces the C2 receipt journal): a goods receipt moves stock only and posts
 * no journal; the bill posts the value as usual and adds stock only for what was not received. Matches are
 * quantities per receipt line, oldest receipt first, in the bill's warehouse. Every case checks the journals and stock.
 */
class GrniPostingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;   // Brill stock product "Mobile App Guidebook Design"
    private const WAREHOUSE = 9;    // Brill Main Warehouse

    private ChartOfAccount $grni;
    private ChartOfAccount $inventory;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $this->grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2199', 'account_name' => 'QA GRNI', 'current_balance' => 0]);
        $this->grni->save();
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->settings(['on', $this->grni->id, $this->inventory->id]);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function settings(array $values): void
    {
        foreach ([GoodsReceiptPolicy::ENABLED, GrniPosting::GRNI_ACCOUNT, GrniPosting::INVENTORY_ACCOUNT] as $i => $key) {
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
    private function bill(PurchaseOrder $order, array $quantities, ?float $price = null, float $taxRate = 0, float $billRate = 1, int $warehouse = self::WAREHOUSE): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), $quantities, self::COMPANY);
        $item = $bill->items()->where('product_id', self::PRODUCT)->firstOrFail();
        $unit = $price ?? (float) $item->unit_price;
        $net = round((float) $item->quantity * $unit, 2);
        $tax = round($net * $taxRate, 2);
        $item->forceFill(['unit_price' => $unit, 'discount_amount' => 0, 'tax_amount' => $tax, 'total_amount' => $net + $tax])->save();
        $others = $bill->items()->where('id', '!=', $item->id)->get();
        $subtotal = $net + $others->sum(fn ($line) => (float) $line->quantity * (float) $line->unit_price);
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => $warehouse, 'subtotal' => $subtotal, 'discount_amount' => 0,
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

    private function receiptJournals(PurchaseOrder $order): int
    {
        return JournalEntry::where('reference_type', 'goods_receipt')->whereIn('reference_id', GoodsReceipt::where('purchase_order_id', $order->id)->pluck('id'))->count();
    }

    private function billMatchRows(PurchaseInvoice $bill): array
    {
        return DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->orderBy('id')
            ->get(['goods_receipt_item_id', 'quantity', 'grni_amount'])->map(fn ($m) => [(int) $m->goods_receipt_item_id, (float) $m->quantity, $m->grni_amount])->all();
    }

    public function test_receipt_moves_stock_only_and_posts_no_journal(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $before = $this->stock();
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$stockLine => 6, $typedLine => 1]]);
        $draft = $this->latest($order);
        $this->assertSame([], app(GrniPosting::class)->previewReceipt($draft)['lines'], 'a receipt previews no journal');
        $this->assertEquals($before, $this->stock(), 'a draft moves nothing');

        $this->post(route('goods-receipts.receive', $draft))->assertSessionHasNoErrors();
        $receipt = $draft->fresh();
        $this->assertTrue($receipt->stock_moved);
        $this->assertNull($receipt->journal_entry_id);
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count(), 'no journal at all');
        $this->assertEquals($before + 6, $this->stock(), 'only the stock line moves stock');
        $this->assertEquals([6.0, 0.0], $receipt->items->pluck('valued_quantity')->map(fn ($v) => (float) $v)->all(), 'the typed line is not valued');
        $this->assertEquals(5.0, (float) $receipt->items->first()->unit_cost, 'kept at the order price for the month-end accrual');
        $this->assertEquals(['quantity' => 6.0, 'value' => 30.0], app(GrniPosting::class)->openByLine([$stockLine])[$stockLine]);
    }

    public function test_partial_bill_with_price_difference_and_tax_posts_the_normal_journal(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 6]);
        $receipt = $this->latest($order);
        $stock = $this->stock();
        $bill = $this->bill($order, [$stockLine => 4], 5.5, 0.05);
        // 4 x 5.50 = 22.00 to Inventory at the bill price, tax 1.10, A/P 23.10. No GRNI, no variance, no stock added.
        $this->assertSame(['1200 D 22.00', '1500 D 1.10', '2000 C 23.10'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($stock, $this->stock(), 'received goods are not stocked twice');
        $this->assertSame([[$receipt->items->first()->id, 4.0, null]], $this->billMatchRows($bill), 'quantity only, on the receipt line');
        $this->assertEquals(['quantity' => 2.0, 'value' => 10.0], app(GrniPosting::class)->openByLine([$stockLine])[$stockLine]);
    }

    public function test_billed_more_than_received_then_received_later_is_not_stocked_twice(): void
    {
        $this->allowBillBeforeReceipt();
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 6]);
        $bill = $this->bill($order, [$stockLine => 8]);
        $this->assertSame(['1200 D 40.00', '2000 C 40.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 8, $this->stock(), 'the 2 not received are stocked by the bill');

        $this->receive($order, [$stockLine => 4], ['receipt_date' => '2026-12-20']);
        $late = $this->latest($order);
        // Of the 4 that arrive, 2 were stocked by the bill already: only 2 are valued and stocked.
        $this->assertEquals(2.0, (float) $late->items->first()->valued_quantity);
        $this->assertNull($late->journal_entry_id);
        $this->assertEquals($start + 10, $this->stock(), 'stock ends at the ordered 10');
    }

    public function test_bill_takes_the_oldest_receipt_first(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 2], ['receipt_date' => '2026-12-12']);
        $newer = $this->latest($order);
        $this->receive($order, [$stockLine => 3], ['receipt_date' => '2026-12-05']);
        $older = $this->latest($order);
        $bill = $this->bill($order, [$stockLine => 4]);
        $this->assertSame([[$older->items->first()->id, 3.0, null], [$newer->items->first()->id, 1.0, null]], $this->billMatchRows($bill));
        // The older receipt is fully billed and cannot be cancelled; the newer one still has 1 unbilled but 2 received.
        $this->post(route('goods-receipts.cancel', $older), ['reason' => 'x'])->assertSessionHasErrors('status');
        $this->post(route('goods-receipts.cancel', $newer), ['reason' => 'x'])->assertSessionHasErrors('status');
    }

    public function test_goods_received_into_another_warehouse_cannot_be_billed_from_this_one(): void
    {
        $other = DB::table('warehouses')->insertGetId(['name' => 'QA Second Warehouse', 'address' => '-', 'city' => '-', 'zip_code' => '-', 'is_active' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 3], ['warehouse_id' => $other]);
        $start = $this->stock();
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();

        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$stockLine => 3], self::COMPANY);
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE])->save();
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertSame('draft', $bill->fresh()->status, 'refused: the goods are in the other warehouse');
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count());
        $this->assertEquals($start, $this->stock());

        $posted = $this->bill($order, [$stockLine => 3], null, 0, 1, $other);
        $this->assertCount(1, $this->billMatchRows($posted), 'billed from the receiving warehouse it matches');
    }

    public function test_return_and_cancellations_reverse_stock_only(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $journals = JournalEntry::where('created_by', self::COMPANY)->count();
        $this->receive($order, [$stockLine => 6]);
        $receipt = $this->latest($order);
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])->assertSessionHasNoErrors();
        $return = $this->latest($order, 'return');
        $this->assertTrue($return->stock_moved);
        $this->assertEquals($start + 4, $this->stock());
        $this->assertEquals(4.0, app(GrniPosting::class)->openByLine([$stockLine])[$stockLine]['quantity']);

        $this->post(route('goods-receipts.cancel', $return), ['reason' => 'Vendor kept them'])->assertSessionHasNoErrors();
        $this->assertEquals($start + 6, $this->stock(), 'cancelling the return brings the goods back');
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Wrong order'])->assertSessionHasNoErrors();
        $this->assertEquals($start, $this->stock());
        $this->assertSame($journals, JournalEntry::where('created_by', self::COMPANY)->count(), 'no journal anywhere');
    }

    public function test_return_after_partial_billing_takes_back_only_the_unbilled_part(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 6]);
        $receipt = $this->latest($order);
        $this->bill($order, [$stockLine => 4]);
        $line = $receipt->items->first()->id;
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-16', 'quantities' => [$line => 3], 'receive' => 1])->assertSessionHasErrors("quantities.$line");
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-16', 'quantities' => [$line => 2], 'receive' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(0.0, app(GrniPosting::class)->openByLine([$stockLine])[$stockLine]['quantity']);
    }

    public function test_billed_receipt_cannot_be_cancelled_until_the_bill_is_reverted(): void
    {
        $this->allowBillBeforeReceipt();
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
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->count());

        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Goods rejected'])->assertSessionHasNoErrors();
        $this->assertEquals($start, $this->stock());

        // Posted again with nothing received: the bill stocks the goods itself.
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertEquals($start + 5, $this->stock());
        $this->assertSame([], $this->billMatchRows($bill->fresh()));
    }

    public function test_cancelling_a_matched_bill_keeps_the_received_stock_and_frees_the_receipt(): void
    {
        // Cancel is for a bill in a closed month: everything happens in November, then November is closed.
        [$order, $stockLine] = $this->order();
        DB::table('purchase_orders')->where('id', $order->id)->update(['order_date' => '2026-11-01']);
        $start = $this->stock();
        $this->receive($order, [$stockLine => 5], ['receipt_date' => '2026-11-10']);
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$stockLine => 5], self::COMPANY);
        $bill->forceFill(['invoice_date' => '2026-11-15', 'due_date' => '2026-12-15', 'warehouse_id' => self::WAREHOUSE])->save();
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHasNoErrors();
        $this->assertSame('posted', $bill->fresh()->status);
        $this->assertCount(1, $this->billMatchRows($bill->fresh()));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_through' => '2026-11-30']);

        $this->post(route('purchase-invoices.cancel', $bill), ['reason' => 'Wrong vendor'])->assertSessionHas('success');
        $this->assertNull(session('error'), (string) session('error'));
        $this->assertEquals($start + 5, $this->stock(), 'the received stock stays: the receipt brought it in');
        $this->assertSame([], $this->billMatchRows($bill->fresh()));
        $this->assertEquals(5.0, app(GrniPosting::class)->openByLine([$stockLine])[$stockLine]['quantity'], 'received not billed again');
    }

    public function test_a_failure_saves_nothing(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();

        // No warehouse for a stock item (none on the order either): the receive is refused and nothing is saved, not even the draft.
        DB::table('purchase_orders')->where('id', $order->id)->update(['warehouse_id' => null]);
        $this->receive($order, [$stockLine => 3], ['warehouse_id' => null])->assertSessionHasErrors('warehouse_id');
        $this->assertSame(0, GoodsReceipt::where('purchase_order_id', $order->id)->count());
        $this->assertEquals($start, $this->stock());

        // Stock already used: the return is refused and the stock is untouched.
        DB::table('purchase_orders')->where('id', $order->id)->update(['warehouse_id' => self::WAREHOUSE]);
        $this->receive($order, [$stockLine => 3]);
        $receipt = $this->latest($order);
        DB::table('warehouse_stocks')->where('warehouse_id', self::WAREHOUSE)->where('product_id', self::PRODUCT)->update(['quantity' => 1]);
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])
            ->assertSessionHasErrors('stock');
        $this->assertEquals(1.0, $this->stock());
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
        $this->assertSame(0, $this->receiptJournals($order));
        $this->assertEquals($start + 2, $this->stock());

        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_through' => '2026-12-31']);
        $this->receive($order, [$stockLine => 1])->assertSessionHas('error');
        $this->assertEquals($start + 2, $this->stock(), 'a closed month moves no stock');
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order->id)->count());
        $this->post(route('goods-receipts.cancel', $this->latest($order)), ['reason' => 'x'])->assertSessionHas('error');
        $this->assertEquals($start + 2, $this->stock());
    }

    public function test_foreign_order_keeps_the_order_rate_cost_and_the_bill_posts_at_its_own_rate(): void
    {
        [$order, $stockLine] = $this->order(3.64, 'USD');
        $this->receive($order, [$stockLine => 2]);
        $receipt = $this->latest($order);
        // 5.00 USD x 3.64 = 18.20 per unit, 36.40 for the accrual; no journal.
        $this->assertEquals([18.2, 36.4], [(float) $receipt->items->first()->unit_cost, (float) $receipt->items->first()->value]);
        $this->assertNull($receipt->journal_entry_id);
        $bill = $this->bill($order, [$stockLine => 2], 5, 0, 3.65);
        $this->assertSame(['1200 D 36.50', '2000 C 36.50'], $this->lines($this->billJournal($bill)));
    }

    public function test_with_goods_receipts_off_bills_post_as_before(): void
    {
        $this->settings(['off', $this->grni->id, $this->inventory->id]);
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 4])->assertForbidden();
        $bill = $this->bill($order, [$stockLine => 4]);
        $this->assertSame(['1200 D 20.00', '2000 C 20.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 4, $this->stock());
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_an_order_bill_without_receipts_posts_as_before(): void
    {
        $this->allowBillBeforeReceipt();
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $bill = $this->bill($order, [$stockLine => 4]);
        $this->assertSame(['1200 D 20.00', '2000 C 20.00'], $this->lines($this->billJournal($bill)));
        $this->assertEquals($start + 4, $this->stock());
        $this->assertSame(0, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_an_old_c2_receipt_with_a_journal_is_reversed_when_cancelled(): void
    {
        [$order, $stockLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 3]);
        $receipt = $this->latest($order);
        // History kept from C2: a posted Dr Inventory / Cr GRNI journal on the receipt.
        $journal = DB::table('journal_entries')->insertGetId(['journal_number' => 'JE-QA-C2-'.uniqid(), 'journal_date' => '2026-12-10', 'entry_type' => 'automatic',
            'reference_type' => 'goods_receipt', 'reference_id' => $receipt->id, 'description' => 'C2 receipt', 'total_debit' => 15, 'total_credit' => 15,
            'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        foreach ([[$this->inventory->id, 15, 0], [$this->grni->id, 0, 15]] as [$account, $debit, $credit]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $journal, 'account_id' => $account, 'debit_amount' => $debit, 'credit_amount' => $credit,
                'description' => 'C2 receipt', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('goods_receipts')->where('id', $receipt->id)->update(['journal_entry_id' => $journal, 'posting_mode' => 'posted']);

        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'Old receipt'])->assertSessionHasNoErrors();
        $this->assertEquals($start, $this->stock());
        $this->assertSame(0.0, $this->gl($this->grni), 'the old GRNI credit is reversed');
        $this->assertSame(1, JournalEntry::where('reference_type', 'goods_receipt_reversal')->where('reference_id', $receipt->id)->count());
    }

    public function test_grni_report_shows_received_not_billed_on_screen_print_and_excel(): void
    {
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 6]);
        $this->bill($order, [$stockLine => 4], 5.5);
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'grni-reconciliation']))->assertOk()->json();
        $row = collect($report['rows'])->firstWhere('po', $order->purchase_order_number);
        $this->assertEquals([6, 4, 2, 10], [$row['received'], $row['billed'], $row['open_qty'], $row['open_value']]);
        $summary = collect($report['summary'])->pluck('value', 'label');
        $this->assertEquals($this->gl($this->grni), $summary->first(fn ($v, $k) => str_starts_with($k, 'GL balance')), 'shown, not compared');
        $this->assertFalse($summary->has('Difference'));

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
        $posting = company_setting(GrniPosting::POSTING, self::COMPANY);
        $this->get(route('goods-receipts.settings'))->assertOk()->assertInertia(fn ($page) => $page->missing('settings.posting')->missing('settings.variance_account_id'));
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'grni_account_id' => $this->grni->id, 'inventory_account_id' => $this->grni->id])
            ->assertSessionHasErrors('inventory_account_id');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'grni_account_id' => $this->inventory->id, 'inventory_account_id' => $this->grni->id])
            ->assertSessionHasErrors('grni_account_id');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true, 'grni_account_id' => $this->grni->id, 'inventory_account_id' => $this->inventory->id])
            ->assertSessionHasNoErrors();
        $this->assertTrue(GrniPosting::enabled(self::COMPANY));
        $this->assertSame($posting, company_setting(GrniPosting::POSTING, self::COMPANY), 'the old posting switch row is left as it was');

        $staffId = DB::table('users')->insertGetId(['name' => 'GRNI Staff', 'email' => 'grni-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY,
            'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $this->actingAs($staff)->withSession([AuthSessionService::SESSION_KEY => 1]);
        $this->get(route('goods-receipts.settings'))->assertForbidden();
        $this->put(route('goods-receipts.settings.update'), ['enabled' => true])->assertForbidden();
    }

    /** Shakir #51 (C1a 8c): with no GRNI lines on the bill, a tagged expense line keeps its project in full. */
    public function test_a_tagged_bill_matched_to_a_receipt_keeps_its_project_on_the_whole_line(): void
    {
        $this->allowBillBeforeReceipt();
        $project = \Workdo\Account\Models\FinanceProject::forceCreate(['code' => 'PRJ-GRNI', 'name' => 'PRJ-GRNI', 'status' => 'active', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $expense = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        [$order, $stockLine] = $this->order();
        $this->receive($order, [$stockLine => 4]);
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$stockLine => 6], self::COMPANY);
        $item = $bill->items()->where('product_id', self::PRODUCT)->firstOrFail();
        $this->assertNull($item->project_id, 'PO conversion gives no project');
        $item->forceFill(['unit_price' => 5.5, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 33, 'account_id' => $expense->id, 'project_id' => $project->id])->save();
        $bill->items()->where('id', '!=', $item->id)->delete();
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => 33, 'discount_amount' => 0,
            'tax_amount' => 0, 'total_amount' => 33, 'exchange_rate' => 1])->save();
        $this->post(route('purchase-invoices.post', $bill));
        $this->assertNull(session('error'), (string) session('error'));

        $lines = DB::table('journal_entry_items as i')->join('chart_of_accounts as a', 'a.id', '=', 'i.account_id')->where('i.journal_entry_id', $this->billJournal($bill))
            ->orderBy('i.id')->get(['a.account_code', 'i.project_id', 'i.debit_amount', 'i.credit_amount'])
            ->map(fn ($l) => [$l->account_code, $l->project_id ? 'P' : null, (float) $l->debit_amount, (float) $l->credit_amount])->all();
        $this->assertSame([['5100', 'P', 33.0, 0.0], ['2000', null, 0.0, 33.0]], $lines);
    }

    /** D1b: lets the test vendor bill stocked goods before they are received. */
    private function allowBillBeforeReceipt(): void
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $vendor)->update(['allow_bill_before_receipt' => true]);
    }
}
