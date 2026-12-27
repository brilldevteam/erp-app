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
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/** Shakir Part C stage C3 (PROVISIONAL): three-way match of order, goods receipt and bill; warnings by default, blocking optional. */
class ThreeWayMatchTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;
    private const OTHER_PRODUCT = 1297;
    private const WAREHOUSE = 9;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->set([GoodsReceiptPolicy::ENABLED => 'on', GrniPosting::POSTING => 'off', ThreeWayMatch::QTY_TOLERANCE => '0', ThreeWayMatch::PRICE_TOLERANCE => '0', ThreeWayMatch::BLOCK => 'off']);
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

    /** Issued order: 10 of the stock product at 5.00. */
    private function order(): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-3W-'.uniqid(), 'vendor_id' => $vendor, 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => self::PRODUCT, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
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

    /** A draft bill from the order at the given price (and quantity, when the bill line is edited afterwards). */
    private function draftBill(PurchaseOrder $order, int $line, float $quantity, float $price = 5, ?float $editedQuantity = null): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line => $quantity], self::COMPANY);
        $item = $bill->items()->firstOrFail();
        $qty = $editedQuantity ?? (float) $item->quantity;
        $item->forceFill(['quantity' => $qty, 'unit_price' => $price, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $qty * $price])->save();
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => $qty * $price,
            'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $qty * $price])->save();

        return $bill->fresh();
    }

    private function states(PurchaseInvoice $bill): array
    {
        return array_map(fn ($row) => $row['states'], app(ThreeWayMatch::class)->lines($bill));
    }

    public function test_every_mismatch_state(): void
    {
        [$order, $line] = $this->order();
        $this->assertSame([['not_received']], $this->states($this->draftBill($order, $line, 2)), 'nothing received yet');

        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->assertSame([['matched']], $this->states($this->draftBill($order, $line, 6)));

        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->assertSame([['billed_above_received']], $this->states($this->draftBill($order, $line, 8)));

        [$order, $line] = $this->order();
        $this->receive($order, $line, 10);
        $this->assertSame([['billed_above_ordered', 'billed_above_received']], $this->states($this->draftBill($order, $line, 10, 5, 12)), 'bill line edited above the order');

        [$order, $line] = $this->order();
        $this->receive($order, $line, 4);
        $this->assertSame([['price_above_order']], $this->states($this->draftBill($order, $line, 4, 5.5)));

        [$order, $line] = $this->order();
        $this->receive($order, $line, 4);
        $bill = $this->draftBill($order, $line, 4, 4.5);
        $this->assertSame([['price_below_order']], $this->states($bill));

        // A stock line added to an order bill that is not on the order.
        $bill->items()->create(['product_id' => self::OTHER_PRODUCT, 'quantity' => 1, 'unit_price' => 3, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 3]);
        DB::table('product_service_items')->where('id', self::OTHER_PRODUCT)->update(['type' => 'product']);
        $this->assertSame([['price_below_order'], ['not_on_order']], $this->states($bill->fresh()));
    }

    public function test_tolerances_widen_the_match(): void
    {
        $this->set([ThreeWayMatch::QTY_TOLERANCE => '20', ThreeWayMatch::PRICE_TOLERANCE => '10']);
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        // 20% of 10 ordered = 2 extra: 8 billed against 6 received is inside; 5.40 is inside 10% of 5.00.
        $this->assertSame([['matched']], $this->states($this->draftBill($order, $line, 8, 5.4)));

        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $this->assertSame([['billed_above_received', 'price_above_order']], $this->states($this->draftBill($order, $line, 9, 5.6)));
    }

    public function test_partial_receipts_and_bills_and_returns_count_to_date(): void
    {
        [$order, $line] = $this->order();
        $first = $this->receive($order, $line, 4);
        $bill1 = $this->draftBill($order, $line, 4);
        $this->assertSame([['matched']], $this->states($bill1));
        $this->post(route('purchase-invoices.post', $bill1));
        $this->assertSame('posted', $bill1->fresh()->status);

        $this->receive($order, $line, 3);
        $this->assertSame([['matched']], $this->states($this->draftBill($order, $line, 3)), '7 billed to date against 7 received');

        // Returning goods of a receipt before they are billed lowers what was received.
        [$order, $line] = $this->order();
        $receipt = $this->receive($order, $line, 6);
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 2], 'receive' => 1])->assertSessionHasNoErrors();
        $bill = $this->draftBill($order, $line, 6);
        $rows = app(ThreeWayMatch::class)->lines($bill);
        $this->assertSame([4.0, 6.0, ['billed_above_received']], [$rows[0]['received'], $rows[0]['billed_to_date'], $rows[0]['states']]);
    }

    public function test_warnings_do_not_stop_posting_by_default(): void
    {
        [$order, $line] = $this->order();
        $bill = $this->draftBill($order, $line, 3);
        $this->assertSame(1, app(ThreeWayMatch::class)->summary($bill)['exceptions']);
        $this->assertFalse(app(ThreeWayMatch::class)->summary($bill)['blocked']);
        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->assertSame('posted', $bill->fresh()->status);
        $this->assertSame(0, DB::table('invoice_status_histories')->where('document_id', $bill->id)->where('action', 'three_way_override')->count());
    }

    public function test_blocking_needs_permission_and_reason_and_posts_once(): void
    {
        $this->set([ThreeWayMatch::BLOCK => 'on']);
        [$order, $line] = $this->order();
        $bill = $this->draftBill($order, $line, 3);
        $journals = fn () => JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->count();

        $this->post(route('purchase-invoices.post', $bill))->assertSessionHas('error');
        $this->assertSame(['draft', 0], [$bill->fresh()->status, $journals()]);

        // Staff who may post but not override: refused even with a reason.
        $staffId = DB::table('users')->insertGetId(['name' => '3W Staff', 'email' => '3w-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $staff->givePermissionTo(['post-purchase-invoices', 'view-purchase-invoices']);
        $this->signIn($staff->fresh());
        $this->post(route('purchase-invoices.post', $bill), ['three_way_override_reason' => 'Urgent'])->assertSessionHas('error');
        $this->assertSame('draft', $bill->fresh()->status);

        // The company may override, but only with a reason.
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->post(route('purchase-invoices.post', $bill), ['three_way_override_reason' => '   '])->assertSessionHas('error');
        $this->assertSame('draft', $bill->fresh()->status);
        $this->post(route('purchase-invoices.post', $bill), ['three_way_override_reason' => 'Goods arrived, receipt to follow'])->assertSessionMissing('error');
        $this->assertSame(['posted', 1], [$bill->fresh()->status, $journals()]);
        $history = DB::table('invoice_status_histories')->where('document_id', $bill->id)->where('action', 'three_way_override')->sole();
        $this->assertSame('Goods arrived, receipt to follow', $history->reason);
        $this->assertSame(['not_received'], json_decode($history->metadata, true)['exceptions'][0]['states']);

        // The same request again (double click) posts nothing more.
        $this->post(route('purchase-invoices.post', $bill), ['three_way_override_reason' => 'Goods arrived, receipt to follow'])->assertSessionHas('error');
        $this->assertSame(1, $journals());
        $this->assertSame(1, DB::table('invoice_status_histories')->where('document_id', $bill->id)->where('action', 'three_way_override')->count());

        // A bill that matches posts without an override while blocking is on.
        [$order, $line] = $this->order();
        $this->receive($order, $line, 5);
        $ok = $this->draftBill($order, $line, 5);
        $this->post(route('purchase-invoices.post', $ok))->assertSessionMissing('error');
        $this->assertSame('posted', $ok->fresh()->status);
    }

    public function test_a_bill_whose_lines_lost_their_order_link_is_still_checked(): void
    {
        // Editing a draft bill recreates its lines, and the order-line links go with the old lines.
        // The bill keeps its order link, so its stock line must show as an exception, not skip the check.
        $this->set([ThreeWayMatch::BLOCK => 'on']);
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $bill = $this->draftBill($order, $line, 6);
        DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $bill->id)->delete();

        $this->assertSame([['not_on_order']], $this->states($bill));
        $this->post(route('purchase-invoices.post', $bill))->assertSessionHas('error');
        $this->assertSame('draft', $bill->fresh()->status);
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'three-way-match-exceptions', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']))->assertOk()->json();
        $this->assertNotNull(collect($report['rows'])->first(fn ($row) => in_array($bill->invoice_number, $row, true)), 'listed in the report');

        // A bill with no order link at all is not a three-way bill.
        DB::table('purchase_order_invoice_links')->where('purchase_invoice_id', $bill->id)->delete();
        $this->assertSame([], $this->states($bill));
    }

    public function test_receipts_switched_off_means_no_check_and_no_block(): void
    {
        $this->set([ThreeWayMatch::BLOCK => 'on']);
        [$order, $line] = $this->order();
        $bill = $this->draftBill($order, $line, 3);
        $this->set([GoodsReceiptPolicy::ENABLED => 'off']);
        $this->assertNull(app(ThreeWayMatch::class)->summary($bill));
        $this->post(route('purchase-invoices.post', $bill))->assertSessionMissing('error');
        $this->assertSame('posted', $bill->fresh()->status);
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'three-way-match-exceptions', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']))->assertOk()->json();
        $this->assertSame([], $report['rows']);
    }

    public function test_report_lists_exceptions_in_every_output_for_its_company_only(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 6);
        $bill = $this->draftBill($order, $line, 8, 5.5);
        $query = ['report' => 'three-way-match-exceptions', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31'];
        $report = $this->getJson(route('double-entry.reports.finance.show', $query))->assertOk()->json();
        $row = collect($report['rows'])->firstWhere('bill', $bill->invoice_number);
        $this->assertSame('Billed more than received, Price above order', $row['result']);
        $this->assertEquals([10, 6, 8, 5, 5.5], [$row['ordered'], $row['received'], $row['billed_to_date'], $row['order_price'], $row['bill_price']]);

        $print = $this->get(route('double-entry.reports.finance.print', $query))->assertOk()->getContent();
        $this->assertStringContainsString($bill->invoice_number, $print);
        $response = $this->get(route('double-entry.reports.finance.excel', $query))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray();
        $this->assertNotNull(collect($sheet)->first(fn ($cells) => in_array($bill->invoice_number, $cells, true) && in_array('Billed more than received, Price above order', $cells, true)));

        $other = User::findOrFail(4);
        $this->signIn($other);
        $theirs = $this->getJson(route('double-entry.reports.finance.show', $query))->assertOk()->json();
        $this->assertNull(collect($theirs['rows'])->firstWhere('bill', $bill->invoice_number));
        $this->get(route('purchase-invoices.show', $bill))->assertNotFound();
    }

    public function test_settings_validate_tolerances_blocking_and_the_inventory_account(): void
    {
        $inventory = GrniPosting::billInventoryAccountId(self::COMPANY);
        $liability = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '2100')->firstOrFail();
        $grni = $liability->replicate(['current_balance'])->fill(['account_code' => '2198', 'account_name' => 'QA GRNI 3W', 'current_balance' => 0]);
        $grni->save();
        $otherAsset = ChartOfAccount::where('created_by', self::COMPANY)->where('normal_balance', 'debit')->where('account_code', 'like', '1%')->where('id', '!=', $inventory)->firstOrFail();
        $variance = ChartOfAccount::where('created_by', self::COMPANY)->where('account_code', '5100')->firstOrFail();
        $base = ['enabled' => true, 'posting' => true, 'grni_account_id' => $grni->id, 'variance_account_id' => $variance->id, 'qty_tolerance' => 0, 'price_tolerance' => 0, 'block' => false];

        $this->put(route('goods-receipts.settings.update'), ['qty_tolerance' => 101] + $base + ['inventory_account_id' => $inventory])->assertSessionHasErrors('qty_tolerance');
        $this->put(route('goods-receipts.settings.update'), ['enabled' => false, 'posting' => false, 'block' => true] + $base)->assertSessionHasErrors('block');
        $this->put(route('goods-receipts.settings.update'), $base + ['inventory_account_id' => $otherAsset->id])->assertSessionHasErrors('inventory_account_id');
        $this->put(route('goods-receipts.settings.update'), $base + ['inventory_account_id' => $otherAsset->id, 'accept_inventory_difference' => true])->assertSessionHasNoErrors();
        $this->assertTrue(GrniPosting::inventoryDiffers(self::COMPANY));
        $report = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'grni-reconciliation']))->assertOk()->json();
        $this->assertTrue(collect($report['notes'])->contains(fn ($note) => str_contains($note, 'different inventory account')));

        $this->put(route('goods-receipts.settings.update'), ['inventory_account_id' => $inventory, 'qty_tolerance' => 5, 'price_tolerance' => 2.5, 'block' => true] + $base)->assertSessionHasNoErrors();
        $this->assertFalse(GrniPosting::inventoryDiffers(self::COMPANY));
        $this->assertSame(['qty' => 5.0, 'price' => 2.5], ThreeWayMatch::tolerances(self::COMPANY));
        $this->assertTrue(ThreeWayMatch::blocking(self::COMPANY));
    }
}
