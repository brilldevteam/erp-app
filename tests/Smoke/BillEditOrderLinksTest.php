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
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/**
 * Editing a draft bill converted from a purchase order keeps each line's link to its order line.
 * Before the fix, the edit recreated the lines and the links were deleted with the old lines.
 */
class BillEditOrderLinksTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;   // Brill stock product
    private const WAREHOUSE = 9;    // Brill Main Warehouse

    private ChartOfAccount $grni;
    private ChartOfAccount $variance;
    private ChartOfAccount $inventory;
    private ChartOfAccount $expense;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $this->expense = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        $this->grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2199', 'account_name' => 'QA GRNI', 'current_balance' => 0]);
        $this->grni->save();
        $this->variance = $this->expense->replicate(['current_balance'])->fill(['account_code' => '5199', 'account_name' => 'QA Price Variance', 'current_balance' => 0]);
        $this->variance->save();
        $this->inventory = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '1200')->firstOrFail();
        $this->set([GoodsReceiptPolicy::ENABLED => 'on', GrniPosting::GRNI_ACCOUNT => (string) $this->grni->id,
            GrniPosting::INVENTORY_ACCOUNT => (string) $this->inventory->id,
            ThreeWayMatch::QTY_TOLERANCE => '0', ThreeWayMatch::PRICE_TOLERANCE => '0', ThreeWayMatch::BLOCK => 'off']);
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function set(array $settings): void
    {
        // D1b: these tests check warnings and edits, not the received-quantity block, so bills follow the ordered quantity.
        $settings += [\Workdo\PurchaseOrder\Services\ThreeWayMatch::GOODS_CONTROL => 'ordered'];
        foreach ($settings as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
    }

    /** Issued order: 10 of the stock product at 5.00 and 4 of a typed line at 20.00. Returns [order, stock line id, typed line id]. */
    private function order(): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-EDIT-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 130, 'total_amount' => 130,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $ids = [];
        foreach ([[self::PRODUCT, 'Stock item', 10, 5], [null, 'QA typed service', 4, 20]] as $i => [$product, $name, $qty, $price]) {
            $line = $order->items()->make()->forceFill(['product_id' => $product, 'item_name' => $name, 'quantity' => $qty, 'unit_price' => $price,
                'subtotal' => $qty * $price, 'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0,
                'total_amount' => $qty * $price, 'line_order' => $i + 1]);
            $line->save();
            $ids[] = $line->id;
        }

        return [$order, $ids[0], $ids[1]];
    }

    private function receive(PurchaseOrder $order, array $quantities): void
    {
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => $quantities, 'receive' => 1])
            ->assertSessionHasNoErrors();
    }

    private function convert(PurchaseOrder $order, array $quantities): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), $quantities, self::COMPANY);
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE])->save();

        return $bill->fresh();
    }

    /** The edit form's lines, as the page sends them back (with each line's id). */
    private function lines(PurchaseInvoice $bill): array
    {
        return $bill->fresh()->items()->orderBy('id')->get()->map(fn ($item) => [
            'id' => $item->id, 'product_id' => $item->product_id, 'item_name' => $item->item_name ?: $item->description,
            'account_id' => $item->product_id ? null : $this->expense->id, 'quantity' => (float) $item->quantity, 'unit_price' => (float) $item->unit_price,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_percentage' => 0, 'tax_percentage' => 0,
        ])->all();
    }

    private function edit(PurchaseInvoice $bill, array $items)
    {
        return $this->put(route('purchase-invoices.update', $bill), [
            'invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'currency_code' => 'QAR', 'exchange_rate' => 1,
            'vendor_id' => $bill->vendor_id, 'warehouse_id' => self::WAREHOUSE, 'items' => $items,
        ]);
    }

    /** Order line id => [linked quantity, quantity of the bill line it points to], for one bill. */
    private function links(PurchaseInvoice $bill): array
    {
        return DB::table('purchase_order_invoice_items as l')->join('purchase_invoice_items as i', 'i.id', '=', 'l.purchase_invoice_item_id')
            ->where('l.purchase_invoice_id', $bill->id)->where('i.invoice_id', $bill->id)->orderBy('l.purchase_order_item_id')
            ->get(['l.purchase_order_item_id', 'l.quantity', 'i.quantity as line_quantity'])
            ->mapWithKeys(fn ($row) => [$row->purchase_order_item_id => [(float) $row->quantity, (float) $row->line_quantity]])->all();
    }

    private function states(PurchaseInvoice $bill): array
    {
        return collect(app(ThreeWayMatch::class)->lines($bill->fresh()))->mapWithKeys(fn ($row) => [$row['item'] => $row['states']])->all();
    }

    private function stock(): float
    {
        return (float) DB::table('warehouse_stocks')->where(['warehouse_id' => self::WAREHOUSE, 'product_id' => self::PRODUCT])->value('quantity');
    }

    private function journal(PurchaseInvoice $bill): array
    {
        $journal = JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->where('status', 'posted')->latest('id')->firstOrFail();

        return DB::table('journal_entry_items')->where('journal_entry_id', $journal->id)->get()
            ->groupBy('account_id')->map(fn ($rows) => round($rows->sum('debit_amount') - $rows->sum('credit_amount'), 2))->all();
    }

    public function test_changed_quantity_and_price_keep_the_links_and_update_billed_quantities(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $this->receive($order, [$stockLine => 6, $typedLine => 2]);
        $bill = $this->convert($order, [$stockLine => 6, $typedLine => 2]);
        $this->assertSame([$stockLine => [6.0, 6.0], $typedLine => [2.0, 2.0]], $this->links($bill));

        $items = $this->lines($bill);
        $items[0]['quantity'] = 4;
        $items[0]['unit_price'] = 5.5;
        $this->edit($bill, $items)->assertSessionHasNoErrors();

        $this->assertSame([$stockLine => [4.0, 4.0], $typedLine => [2.0, 2.0]], $this->links($bill));
        $this->assertSame('partially_billed', $order->fresh()->billing_status);
        $this->assertSame(['Stock item' => ['price_above_order'], 'QA typed service' => ['matched']], $this->states($bill));

        // Saving again, unchanged, changes nothing.
        $this->edit($bill, $this->lines($bill))->assertSessionHasNoErrors();
        $this->edit($bill, $this->lines($bill))->assertSessionHasNoErrors();
        $this->assertSame([$stockLine => [4.0, 4.0], $typedLine => [2.0, 2.0]], $this->links($bill));
        $this->assertSame(2, DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->count());

        // Raising the quantity above what was received or ordered is kept and shown as an exception.
        $items = $this->lines($bill);
        $items[0]['quantity'] = 12;
        $this->edit($bill, $items)->assertSessionHasNoErrors();
        $this->assertSame([12.0, 12.0], $this->links($bill)[$stockLine]);
        $this->assertSame(['billed_above_ordered', 'billed_above_received', 'price_above_order'], $this->states($bill)['Stock item']);
        $this->assertSame('billed', $order->fresh()->billing_status, '12 + 2 >= 14 ordered');
    }

    public function test_reordered_removed_and_added_lines(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $this->receive($order, [$stockLine => 6, $typedLine => 2]);
        $bill = $this->convert($order, [$stockLine => 6, $typedLine => 2]);

        // Reordered: the typed line first. Each link follows its own line.
        $this->edit($bill, array_reverse($this->lines($bill)))->assertSessionHasNoErrors();
        $this->assertSame([$stockLine => [6.0, 6.0], $typedLine => [2.0, 2.0]], $this->links($bill));
        $this->assertSame('QA typed service', $bill->fresh()->items()->orderBy('id')->first()->item_name ?: $bill->fresh()->items()->orderBy('id')->first()->description);

        // The typed line removed, a new stock line added without an id.
        $items = array_values(array_filter($this->lines($bill), fn ($item) => $item['product_id']));
        $items[] = ['product_id' => self::PRODUCT, 'item_name' => null, 'account_id' => null, 'quantity' => 1, 'unit_price' => 5,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_percentage' => 0, 'tax_percentage' => 0];
        $this->edit($bill, $items)->assertSessionHasNoErrors();

        $this->assertSame([$stockLine => [6.0, 6.0]], $this->links($bill), 'removed line took its link; the new line has none');
        $this->assertSame(2, $bill->fresh()->items()->count());
        $states = collect(app(ThreeWayMatch::class)->lines($bill->fresh()))->pluck('states')->all();
        $this->assertSame([['matched'], ['not_on_order']], $states);
        $this->assertSame('partially_billed', $order->fresh()->billing_status);
    }

    public function test_a_linked_line_cannot_change_its_product_but_can_be_replaced_by_a_separate_line(): void
    {
        [$order, $stockLine] = $this->order();
        $bill = $this->convert($order, [$stockLine => 3]);
        $other = (int) DB::table('product_service_items')->where('created_by', self::COMPANY)->where('type', 'product')->where('id', '!=', self::PRODUCT)->value('id');
        $this->assertGreaterThan(0, $other, 'Brill has a second stock product');
        $before = [$this->links($bill), $bill->fresh()->items()->get(['id', 'product_id', 'quantity'])->toArray(), $order->fresh()->billing_status];

        $items = $this->lines($bill);
        $items[0]['product_id'] = $other;
        $this->edit($bill, $items)->assertSessionHasErrors('items');
        $this->assertSame($before, [$this->links($bill), $bill->fresh()->items()->get(['id', 'product_id', 'quantity'])->toArray(), $order->fresh()->billing_status], 'nothing changed');

        // Removing the line and adding a separate line (no id) is allowed; the new line is not on the order.
        $items = [['product_id' => $other, 'item_name' => null, 'account_id' => null, 'quantity' => 3, 'unit_price' => 5,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_percentage' => 0, 'tax_percentage' => 0]];
        $this->edit($bill, $items)->assertSessionHasNoErrors();
        $this->assertSame([], $this->links($bill));
        $this->assertSame('unbilled', $order->fresh()->billing_status);
        $this->assertSame([['not_on_order']], collect(app(ThreeWayMatch::class)->lines($bill->fresh()))->pluck('states')->all());
    }

    public function test_a_line_with_grni_history_cannot_be_removed_after_revert(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $this->receive($order, [$stockLine => 6, $typedLine => 2]);
        $bill = $this->convert($order, [$stockLine => 6, $typedLine => 2]);
        $this->edit($bill, $this->lines($bill))->assertSessionHasNoErrors(); // the typed line needs its account before posting
        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->post(route('purchase-invoices.revert-to-draft', $bill), ['reason' => 'QA remove line'])->assertSessionMissing('error');
        $history = DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->orderBy('id')->get(['id', 'status', 'quantity', 'purchase_invoice_item_id'])->toArray();
        $this->assertNotEmpty($history);
        $before = [$this->links($bill), $bill->fresh()->items()->pluck('id')->all()];

        // The stock line has GRNI history: removing it is refused and nothing changes.
        $items = array_values(array_filter($this->lines($bill), fn ($item) => !$item['product_id']));
        $this->edit($bill, $items)->assertSessionHasErrors('items');
        $this->assertSame($before, [$this->links($bill), $bill->fresh()->items()->pluck('id')->all()]);
        $this->assertEquals($history, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->orderBy('id')->get(['id', 'status', 'quantity', 'purchase_invoice_item_id'])->toArray());

        // The typed line has no GRNI history and may still be removed.
        $items = array_values(array_filter($this->lines($bill), fn ($item) => $item['product_id']));
        $this->edit($bill, $items)->assertSessionHasNoErrors();
        $this->assertSame([$stockLine], array_keys($this->links($bill)));
        $this->assertSame(count($history), DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->count());
    }

    public function test_lines_of_other_bills_or_companies_and_posted_bills_cannot_be_changed(): void
    {
        [$order, $stockLine] = $this->order();
        $bill = $this->convert($order, [$stockLine => 3]);
        $before = [$this->links($bill), $bill->fresh()->items()->pluck('id')->all()];

        $otherBillLine = (int) DB::table('purchase_invoice_items as i')->join('purchase_invoices as b', 'b.id', '=', 'i.invoice_id')
            ->where('b.created_by', self::COMPANY)->where('b.id', '!=', $bill->id)->value('i.id');
        $otherCompanyLine = (int) DB::table('purchase_invoice_items as i')->join('purchase_invoices as b', 'b.id', '=', 'i.invoice_id')
            ->where('b.created_by', '!=', self::COMPANY)->value('i.id');
        foreach ([$otherBillLine, $otherCompanyLine] as $foreignId) {
            $items = $this->lines($bill);
            $items[0]['id'] = $foreignId;
            $this->edit($bill, $items)->assertSessionHasErrors('items');
            $this->assertSame($before, [$this->links($bill), $bill->fresh()->items()->pluck('id')->all()]);
        }

        // The same line sent twice would take the link twice.
        $items = $this->lines($bill);
        $this->edit($bill, [$items[0], $items[0]])->assertSessionHasErrors('items');
        $this->assertSame($before, [$this->links($bill), $bill->fresh()->items()->pluck('id')->all()]);

        // Another company's bill cannot be edited at all.
        $foreign = PurchaseInvoice::where('created_by', '!=', self::COMPANY)->where('status', 'draft')->first()
            ?? PurchaseInvoice::where('created_by', '!=', self::COMPANY)->firstOrFail();
        $foreignLines = DB::table('purchase_invoice_items')->where('invoice_id', $foreign->id)->pluck('id')->all();
        $this->edit($foreign, $items);
        $this->assertSame($foreignLines, DB::table('purchase_invoice_items')->where('invoice_id', $foreign->id)->pluck('id')->all());

        // A posted bill is not changed.
        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $posted = [$this->links($bill), $bill->fresh()->items()->get(['id', 'quantity', 'unit_price'])->toArray()];
        $items = $this->lines($bill);
        $items[0]['quantity'] = 1;
        $this->edit($bill, $items);
        $this->assertSame($posted, [$this->links($bill), $bill->fresh()->items()->get(['id', 'quantity', 'unit_price'])->toArray()]);
    }

    public function test_grni_off_edit_then_post_moves_stock_once_and_posts_the_bill_lines(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $start = $this->stock();
        $bill = $this->convert($order, [$stockLine => 6, $typedLine => 2]);
        $items = array_reverse($this->lines($bill));
        $items[1]['unit_price'] = 5.5;
        $this->edit($bill, $items)->assertSessionHasNoErrors();

        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->assertSame('posted', $bill->fresh()->status);
        $this->assertEquals($start + 6, $this->stock());
        $journal = $this->journal($bill);
        $this->assertEquals(33.0, $journal[$this->inventory->id]);
        $this->assertEquals(40.0, $journal[$this->expense->id]);
        $this->assertEquals(0.0, round(array_sum($journal), 2), 'balanced');
        $this->assertArrayNotHasKey($this->grni->id, $journal);
        $this->assertSame([$stockLine => [6.0, 6.0], $typedLine => [2.0, 2.0]], $this->links($bill));
    }

    /** Finance phase 2 D1a: receipts move stock only; the bill posts its normal journal and matches the receipt once. */
    public function test_receipts_on_edit_then_post_matches_once_and_keeps_history_through_revert(): void
    {
        [$order, $stockLine, $typedLine] = $this->order();
        $start = $this->stock();
        $this->receive($order, [$stockLine => 6, $typedLine => 2]);
        $this->assertEquals($start + 6, $this->stock());

        $bill = $this->convert($order, [$stockLine => 6, $typedLine => 2]);
        $items = array_reverse($this->lines($bill));
        $items[1]['unit_price'] = 5.5;
        $this->edit($bill, $items)->assertSessionHasNoErrors();
        $this->edit($bill, $this->lines($bill))->assertSessionHasNoErrors();

        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->assertEquals($start + 6, $this->stock(), 'the bill does not add the received stock again');
        $journal = $this->journal($bill);
        $this->assertEquals(33.0, $journal[$this->inventory->id], '6 x 5.50 at the bill price');
        $this->assertArrayNotHasKey($this->grni->id, $journal);
        $this->assertArrayNotHasKey($this->variance->id, $journal);
        $this->assertEquals(0.0, round(array_sum($journal), 2), 'balanced');

        // Revert to draft, edit, post again: the old matches stay as history on the new lines, GRNI clears once.
        $this->post(route('purchase-invoices.revert-to-draft', $bill), ['reason' => 'QA edit after revert'])->assertSessionMissing('error');
        $this->assertSame('draft', $bill->fresh()->status);
        $this->assertEquals($start + 6, $this->stock());
        $history = DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'reversed')->count();
        $this->assertGreaterThan(0, $history);

        $items = $this->lines($bill);
        $stockIndex = $items[0]['product_id'] ? 0 : 1;
        $items[$stockIndex]['unit_price'] = 5;
        $this->edit($bill, $items)->assertSessionHasNoErrors();
        $lineIds = $bill->fresh()->items()->pluck('id')->all();
        $this->assertSame($history, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'reversed')
            ->whereIn('purchase_invoice_item_id', $lineIds)->count(), 'history moved to the new lines');

        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->assertEquals($start + 6, $this->stock());
        $journal = $this->journal($bill);
        $this->assertEquals(30.0, $journal[$this->inventory->id]);
        $this->assertArrayNotHasKey($this->grni->id, $journal);
        $this->assertSame(1, DB::table('goods_receipt_bill_matches')->where('purchase_invoice_id', $bill->id)->where('status', 'active')->count());
        $grniBalance = DB::table('journal_entry_items as i')->join('journal_entries as j', 'j.id', '=', 'i.journal_entry_id')
            ->where('i.account_id', $this->grni->id)->whereIn('j.status', ['posted', 'reversed'])->selectRaw('SUM(i.credit_amount - i.debit_amount) b')->value('b');
        $this->assertEquals(0.0, round((float) $grniBalance, 2), 'receipts and bills never touch GRNI');
    }
}
