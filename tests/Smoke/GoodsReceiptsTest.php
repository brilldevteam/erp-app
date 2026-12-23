<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\PurchaseOrder\Models\GoodsReceipt;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;

/**
 * Shakir Part C, stage 1: goods receipts and returns against purchase order lines.
 * Quantities only: no stock movement and no journal. Fixture rows roll back with the test transaction.
 */
class GoodsReceiptsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER_COMPANY = 4;

    protected function setUp(): void
    {
        parent::setUp();
        setSetting(GoodsReceiptPolicy::ENABLED, 'on', self::COMPANY);
        $this->signIn(User::findOrFail(self::COMPANY));
    }

    protected function tearDown(): void
    {
        // The setting row is rolled back with the test; drop the cached copy too.
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    public function test_everything_is_refused_while_the_company_switch_is_off(): void
    {
        [$order, $a] = $this->order();
        $this->receive($order, [$a => 2])->assertRedirect();
        $receipt = $this->latest($order);
        setSetting(GoodsReceiptPolicy::ENABLED, 'off', self::COMPANY);

        $this->get(route('goods-receipts.create', $order))->assertForbidden();
        $this->receive($order, [$a => 1])->assertForbidden();
        $this->get(route('goods-receipts.show', $receipt))->assertForbidden();
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'x'])->assertForbidden();
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$receipt->items->first()->id => 1]])->assertForbidden();
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order)->count());
        $this->assertSame('received', $receipt->fresh()->status);

        $this->get(route('goods-receipts.index'))->assertOk()->assertInertia(fn ($page) => $page->where('enabled', false));
        $this->get(route('purchase-orders.show', $order))->assertOk()->assertInertia(fn ($page) => $page->where('goodsReceiptsEnabled', false));
        $this->assertFalse(GoodsReceiptPolicy::enabled(self::OTHER_COMPANY));
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    /** An issued order with two lines: 10 of A at 5.00 and 4 of B at 12.50. */
    private function order(int $company = self::COMPANY, string $status = 'issued'): array
    {
        $vendor = (int) DB::table('purchase_invoices')->where('created_by', $company)->value('vendor_id')
            ?: (int) DB::table('users')->where('created_by', $company)->where('type', 'vendor')->value('id');
        $id = DB::table('purchase_orders')->insertGetId([
            'purchase_order_number' => 'PO-GR-'.uniqid(), 'order_date' => '2026-12-01', 'vendor_id' => $vendor,
            'currency_code' => 'QAR', 'order_status' => $status, 'billing_status' => 'unbilled',
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $a = DB::table('purchase_order_items')->insertGetId(['purchase_order_id' => $id, 'item_name' => 'GR item A', 'quantity' => 10, 'unit_price' => 5, 'line_order' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $b = DB::table('purchase_order_items')->insertGetId(['purchase_order_id' => $id, 'item_name' => 'GR item B', 'quantity' => 4, 'unit_price' => 12.5, 'line_order' => 2, 'created_at' => now(), 'updated_at' => now()]);

        return [$id, $a, $b];
    }

    private function receive(int $order, array $quantities, array $extra = [])
    {
        return $this->post(route('goods-receipts.store', $order), $extra + [
            'receipt_date' => '2026-12-10', 'quantities' => $quantities, 'receive' => 1,
        ]);
    }

    private function receiptStatus(int $order): string
    {
        return (string) DB::table('purchase_orders')->where('id', $order)->value('receipt_status');
    }

    private function latest(int $order, string $type = 'receipt'): GoodsReceipt
    {
        return GoodsReceipt::where('purchase_order_id', $order)->where('type', $type)->latest('id')->firstOrFail();
    }

    public function test_partial_receipts_until_complete_and_no_over_receipt(): void
    {
        [$order, $a, $b] = $this->order();
        $journals = DB::table('journal_entries')->count();
        $stock = DB::table('warehouse_stocks')->sum('quantity');
        $movements = DB::table('stock_movements')->count();

        $this->receive($order, [$a => 6])->assertRedirect()->assertSessionHasNoErrors();
        $first = $this->latest($order);
        $this->assertSame('received', $first->status);
        $this->assertMatchesRegularExpression('/^GRN-2026-12-\d{3}$/', $first->receipt_number);
        $this->assertEquals(5, $first->items->first()->unit_price, 'the order price is kept on the line');
        $this->assertSame('partially_received', $this->receiptStatus($order));

        $this->receive($order, [$a => 5])->assertSessionHasErrors("quantities.$a");
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order)->count(), 'a refused receipt saves nothing');

        $this->receive($order, [$a => 4, $b => 4])->assertSessionHasNoErrors();
        $this->assertSame('received', $this->receiptStatus($order));
        $this->receive($order, [$a => 0.0001])->assertSessionHasErrors("quantities.$a");

        // Stage 1 records quantities only.
        $this->assertSame($journals, DB::table('journal_entries')->count(), 'no journal');
        $this->assertEquals($stock, DB::table('warehouse_stocks')->sum('quantity'), 'no stock change');
        $this->assertSame($movements, DB::table('stock_movements')->count(), 'no stock movement');
    }

    public function test_draft_is_checked_again_when_received(): void
    {
        [$order, $a] = $this->order();
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'quantities' => [$a => 7]])->assertSessionHasNoErrors();
        $draft = $this->latest($order);
        $this->assertSame('draft', $draft->status);
        $this->assertSame('not_received', $this->receiptStatus($order), 'a draft does not count');

        $this->receive($order, [$a => 5])->assertSessionHasNoErrors();
        // The draft of 7 no longer fits: only 5 are still open.
        $this->post(route('goods-receipts.receive', $draft))->assertSessionHasErrors('quantities');
        $this->assertSame('draft', $draft->fresh()->status);

        $this->delete(route('goods-receipts.destroy', $draft))->assertRedirect();
        $this->assertNull(GoodsReceipt::find($draft->id), 'a draft can be deleted');
        $received = $this->latest($order);
        $this->delete(route('goods-receipts.destroy', $received))->assertSessionHasErrors('status');
        $this->assertNotNull($received->fresh(), 'a received document is never deleted');
    }

    public function test_same_request_token_saves_once(): void
    {
        [$order, $a] = $this->order();
        $token = 'tok-'.uniqid();
        $this->receive($order, [$a => 3], ['request_token' => $token])->assertSessionHasNoErrors();
        $this->receive($order, [$a => 3], ['request_token' => $token])->assertSessionHasNoErrors();
        $this->assertSame(1, GoodsReceipt::where('purchase_order_id', $order)->count(), 'a double submit makes one receipt');
        $this->assertEquals(3, DB::table('goods_receipt_items')->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')
            ->where('goods_receipts.purchase_order_id', $order)->sum('goods_receipt_items.quantity'));
    }

    public function test_only_issued_orders_and_valid_dates(): void
    {
        [$draftOrder, $a] = $this->order(self::COMPANY, 'approved');
        $this->receive($draftOrder, [$a => 1])->assertSessionHasErrors('purchase_order');

        [$order, $a] = $this->order();
        $this->receive($order, [$a => 1], ['receipt_date' => '2026-11-30'])->assertSessionHasErrors('receipt_date');
        $this->receive($order, [$a => 1], ['receipt_date' => now()->addDay()->toDateString()])->assertSessionHasErrors('receipt_date');
        $this->receive($order, [$a => 0])->assertSessionHasErrors('quantities');
        $this->assertSame(0, GoodsReceipt::where('purchase_order_id', $order)->count());
    }

    public function test_returns_are_limited_to_the_receipt_and_to_unbilled_quantity(): void
    {
        [$order, $a] = $this->order();
        $this->receive($order, [$a => 6])->assertSessionHasNoErrors();
        $receipt = $this->latest($order);
        $line = $receipt->items->first();

        $return = fn (float $qty) => $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [$line->id => $qty], 'receive' => 1]);
        $return(7)->assertSessionHasErrors("quantities.{$line->id}");
        $return(2)->assertSessionHasNoErrors();
        $this->assertMatchesRegularExpression('/^GRT-2026-12-\d{3}$/', $this->latest($order, 'return')->receipt_number);
        $this->assertSame('partially_received', $this->receiptStatus($order));

        // 4 left on the receipt; 3 of them billed through the order line: only 1 can still go back here.
        $bill = DB::table('purchase_invoices')->insertGetId(['invoice_number' => 'GR-BILL-'.uniqid(), 'invoice_date' => '2026-12-12', 'due_date' => '2027-01-12',
            'vendor_id' => $receipt->vendor_id, 'currency_code' => 'QAR', 'status' => 'draft', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_order_invoice_items')->insert(['purchase_order_item_id' => $a, 'purchase_invoice_id' => $bill, 'quantity' => 3, 'created_at' => now(), 'updated_at' => now()]);
        $return(2)->assertSessionHasErrors("quantities.{$line->id}");
        $return(1)->assertSessionHasNoErrors();

        // A receipt with live returns cannot be cancelled; cancelling a return brings the goods back in.
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'test'])->assertSessionHasErrors('status');
        $this->post(route('goods-receipts.cancel', $this->latest($order, 'return')), ['reason' => 'wrong return'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $this->latest($order, 'return')->status);
    }

    public function test_cancel_needs_reason_and_open_month(): void
    {
        [$order, $a] = $this->order();
        $this->receive($order, [$a => 10])->assertSessionHasNoErrors();
        $receipt = $this->latest($order);

        $this->post(route('goods-receipts.cancel', $receipt), [])->assertSessionHasErrors('reason');

        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_through' => '2026-12-31']);
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'closed'])->assertSessionHas('error');
        $this->assertSame('received', $receipt->fresh()->status, 'a closed month refuses the cancel');
        [$second, $b] = $this->order();
        $this->receive($second, [$b => 1])->assertSessionHas('error');
        $this->assertSame(0, GoodsReceipt::where('purchase_order_id', $second)->count(), 'a closed month refuses the receipt and saves nothing');

        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_through' => null]);
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'wrong delivery'])->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $receipt->fresh()->status);
        $this->assertSame('not_received', $this->receiptStatus($order));
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'again'])->assertSessionHasErrors('status');
    }

    public function test_every_change_is_in_the_audit_trail(): void
    {
        [$order, $a] = $this->order();
        $this->receive($order, [$a => 2])->assertSessionHasNoErrors();
        $receipt = $this->latest($order);
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'audit check'])->assertSessionHasNoErrors();

        $actions = DB::table('audit_logs')->where('document_type', 'goods_receipt')->where('document_id', $receipt->id)->pluck('action')->all();
        $this->assertContains('created', $actions);
        $this->assertContains('received', $actions);
        $this->assertContains('cancelled', $actions);
        $this->assertSame(self::COMPANY, (int) DB::table('audit_logs')->where('document_type', 'goods_receipt')->where('document_id', $receipt->id)->value('company_id'));
    }

    public function test_other_company_and_missing_permissions_are_refused(): void
    {
        [$order, $a] = $this->order();
        $this->receive($order, [$a => 2])->assertSessionHasNoErrors();
        $receipt = $this->latest($order);

        // Another company: the global EnsureRouteModelsBelongToCompany guard answers "not found".
        $this->signIn(User::findOrFail(self::OTHER_COMPANY));
        $this->get(route('goods-receipts.show', $receipt))->assertNotFound();
        $this->get(route('goods-receipts.create', $order))->assertNotFound();
        $this->receive($order, [$a => 1])->assertNotFound();
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'x'])->assertNotFound();
        $this->post(route('goods-receipts.return.store', $receipt), ['receipt_date' => '2026-12-11', 'quantities' => [1 => 1]])->assertNotFound();
        $this->assertSame('received', $receipt->fresh()->status);
        $this->assertStringNotContainsString($receipt->receipt_number, $this->get(route('goods-receipts.index'))->assertOk()->getContent());

        $id = DB::table('users')->insertGetId([
            'name' => 'GR Staff', 'email' => 'gr-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-goods-receipts', 'create-goods-receipts', 'manage-any-goods-receipts']);
        $this->signIn($staff->fresh());
        $this->receive($order, [$a => 1])->assertForbidden(); // may save drafts, not receive
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'quantities' => [$a => 1]])->assertSessionHasNoErrors();
        $this->post(route('goods-receipts.cancel', $receipt), ['reason' => 'x'])->assertForbidden();
    }
}
