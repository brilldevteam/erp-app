<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\Account\Models\Vendor;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\GoodsReceiptPolicy;
use Workdo\PurchaseOrder\Services\GrniPosting;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;
use Workdo\PurchaseOrder\Services\ThreeWayMatch;

/** Finance phase 2, D1b: bill controls (ordered-quantity ceiling, bill before receipt, posting snapshot, To check). */
class BillControlsTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const PRODUCT = 1287;
    private const WAREHOUSE = 9;

    protected function setUp(): void
    {
        parent::setUp();
        $this->signIn(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->set([GoodsReceiptPolicy::ENABLED => 'on', ThreeWayMatch::QTY_TOLERANCE => '0', ThreeWayMatch::PRICE_TOLERANCE => '0',
            ThreeWayMatch::BLOCK => 'off', ThreeWayMatch::GOODS_CONTROL => 'received']);
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $this->vendorUser())->update(['allow_bill_before_receipt' => false]);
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
        foreach ($settings as $key => $value) {
            setSetting($key, $value, self::COMPANY);
        }
    }

    private function vendorUser(): int
    {
        return (int) DB::table('purchase_invoices')->where('created_by', self::COMPANY)->value('vendor_id');
    }

    /** Issued order: 10 of the given product at 5.00. */
    private function order(int $product = self::PRODUCT): array
    {
        $order = new PurchaseOrder();
        $order->forceFill(['purchase_order_number' => 'PO-D1B-'.uniqid(), 'vendor_id' => $this->vendorUser(), 'warehouse_id' => self::WAREHOUSE, 'order_date' => '2026-12-01',
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 50, 'total_amount' => 50,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        $line = $order->items()->make()->forceFill(['product_id' => $product, 'item_name' => 'Stock item', 'quantity' => 10, 'unit_price' => 5, 'subtotal' => 50,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 50, 'line_order' => 1]);
        $line->save();

        return [$order, $line->id];
    }

    private function receive(PurchaseOrder $order, int $line, float $quantity): void
    {
        $this->post(route('goods-receipts.store', $order), ['receipt_date' => '2026-12-10', 'warehouse_id' => self::WAREHOUSE, 'quantities' => [$line => $quantity], 'receive' => 1])
            ->assertSessionHasNoErrors();
    }

    /** A draft bill from the order, its line set to the given quantity. */
    private function draftBill(PurchaseOrder $order, int $line, float $quantity): PurchaseInvoice
    {
        $bill = app(PurchaseOrderToInvoiceService::class)->convert($order->fresh(), [$line => 1], self::COMPANY);
        $item = $bill->items()->firstOrFail();
        $item->forceFill(['quantity' => $quantity, 'unit_price' => 5, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $quantity * 5])->save();
        DB::table('purchase_order_invoice_items')->where('purchase_invoice_item_id', $item->id)->update(['quantity' => $quantity]);
        $bill->forceFill(['invoice_date' => '2026-12-15', 'due_date' => '2027-01-15', 'warehouse_id' => self::WAREHOUSE, 'subtotal' => $quantity * 5,
            'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => $quantity * 5])->save();

        return $bill->fresh();
    }

    private function postBill(PurchaseInvoice $bill, array $data = []): ?string
    {
        $response = $this->post(route('purchase-invoices.post', $bill), $data);
        $errors = session('errors');

        return $errors?->first('three_way') ?: (session('error') ?: null);
    }

    private function journals(PurchaseInvoice $bill): int
    {
        return JournalEntry::where('reference_type', 'purchase_invoice')->where('reference_id', $bill->id)->count();
    }

    public function test_ordered_ceiling_counts_posted_bills_only_and_cannot_be_overridden(): void
    {
        $this->set([ThreeWayMatch::GOODS_CONTROL => 'ordered']);
        [$order, $line] = $this->order();
        $this->receive($order, $line, 10);

        $first = $this->draftBill($order, $line, 6);
        $this->assertNull($this->postBill($first));
        $this->assertSame('posted', $first->fresh()->status);

        // A draft reserves nothing: 6 posted + 4 = 10 is allowed while another draft of 3 exists.
        $draft = $this->draftBill($order, $line, 3);
        $second = $this->draftBill($order, $line, 4);
        $this->assertNull($this->postBill($second));
        $this->assertSame('posted', $second->fresh()->status);

        // The draft would now take the line to 13 of 10 ordered: refused, even with an override reason and blocking off.
        $message = $this->postBill($draft, ['three_way_override_reason' => 'Vendor says it is fine']);
        $this->assertStringContainsString('above the 10 ordered', (string) $message);
        $this->assertSame(['draft', 0], [$draft->fresh()->status, $this->journals($draft)]);
    }

    public function test_stocked_goods_cannot_be_billed_before_receipt_unless_the_vendor_may(): void
    {
        [$order, $line] = $this->order();
        $this->receive($order, $line, 4);
        $stock = fn () => (float) DB::table('warehouse_stocks')->where('warehouse_id', self::WAREHOUSE)->where('product_id', self::PRODUCT)->value('quantity');

        $bill = $this->draftBill($order, $line, 6);
        $message = $this->postBill($bill);
        $this->assertStringContainsString('only 4 received', (string) $message);
        $this->assertSame(['draft', 0], [$bill->fresh()->status, $this->journals($bill)]);

        // Up to the received quantity is fine (the same draft, reduced to 4).
        $ok = $bill;
        $ok->items()->firstOrFail()->forceFill(['quantity' => 4, 'total_amount' => 20])->save();
        DB::table('purchase_order_invoice_items')->where('purchase_invoice_id', $ok->id)->update(['quantity' => 4]);
        $ok->forceFill(['subtotal' => 20, 'total_amount' => 20])->save();
        $this->assertNull($this->postBill($ok->fresh()));
        $this->assertSame('posted', $ok->fresh()->status);

        // With the vendor exception the rest can be billed first; the bill adds the unreceived 2 to stock.
        DB::table('vendors')->where('created_by', self::COMPANY)->where('user_id', $this->vendorUser())->update(['allow_bill_before_receipt' => true]);
        $before = $stock();
        $early = $this->draftBill($order, $line, 2);
        $this->assertNull($this->postBill($early));
        $this->assertSame(['posted', 1], [$early->fresh()->status, $this->journals($early)]);
        $this->assertEqualsWithDelta($before + 2, $stock(), 0.0001);

        $history = DB::table('invoice_status_histories')->where('document_id', $early->id)->where('action', 'three_way_snapshot')->sole();
        $this->assertSame('Vendor may bill before receipt', $history->reason);
        $this->assertTrue(json_decode($history->metadata, true)['vendor_bill_before_receipt']);
    }

    public function test_services_are_never_blocked_and_ordered_control_only_warns(): void
    {
        $service = (int) DB::table('product_service_items')->where('created_by', self::COMPANY)->where('type', 'service')->value('id');
        $this->assertGreaterThan(0, $service, 'Brill needs a service item');
        [$order, $line] = $this->order($service);
        $bill = $this->draftBill($order, $line, 5);
        $bill->items()->firstOrFail()->forceFill(['account_id' => \Workdo\Account\Models\ChartOfAccount::billAccountOptions(self::COMPANY)->first(fn ($a) => str_starts_with($a->account_code, '5'))->id])->save();
        $this->assertNull($this->postBill($bill), 'a service line with nothing received still posts');
        $this->assertSame('posted', $bill->fresh()->status);

        // Ordered control: a stocked line billed before receipt only warns, and the warning is kept at posting.
        $this->set([ThreeWayMatch::GOODS_CONTROL => 'ordered']);
        [$order, $line] = $this->order();
        $goods = $this->draftBill($order, $line, 3);
        $this->assertSame(1, app(ThreeWayMatch::class)->summary($goods)['exceptions']);
        $this->assertNull($this->postBill($goods));
        $this->assertSame('posted', $goods->fresh()->status);
        $history = DB::table('invoice_status_histories')->where('document_id', $goods->id)->where('action', 'three_way_snapshot')->sole();
        $this->assertSame('Posted with a three-way match exception', $history->reason);
        $this->assertSame(['not_received'], json_decode($history->metadata, true)['exceptions'][0]['states']);

        // A posted bill with an exception is "To check" on the list and the bill page; a matched one is not.
        [$order, $line] = $this->order();
        $this->receive($order, $line, 5);
        $matched = $this->draftBill($order, $line, 5);
        $this->postBill($matched);
        $ids = app(ThreeWayMatch::class)->toCheckIds(PurchaseInvoice::whereIn('id', [$goods->id, $matched->id])->get());
        $this->assertSame([$goods->id], array_values(array_map('intval', $ids)));
        $this->assertTrue(app(ThreeWayMatch::class)->summary($goods->fresh())['to_check']);
        $this->assertFalse(app(ThreeWayMatch::class)->summary($matched->fresh())['to_check']);
    }

    public function test_vendor_exception_needs_its_own_permission_and_is_audited(): void
    {
        $vendor = Vendor::where('created_by', self::COMPANY)->where('user_id', $this->vendorUser())->firstOrFail();
        $payload = ['company_name' => $vendor->company_name, 'contact_person_name' => $vendor->contact_person_name ?: 'Contact',
            'contact_person_email' => $vendor->contact_person_email, 'portal_access_enabled' => false,
            'billing_address' => $vendor->billing_address ?: [], 'same_as_billing' => true, 'shipping_address' => $vendor->billing_address ?: [],
            'allow_bill_before_receipt' => true];

        // Staff who may edit vendors but not grant the exception: the rest saves, the flag does not.
        $staffId = DB::table('users')->insertGetId(['name' => 'D1B Staff', 'email' => 'd1b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($staffId);
        $staff->givePermissionTo(['manage-vendors', 'edit-vendors']);
        $this->signIn($staff->fresh());
        $this->put(route('account.vendors.update', $vendor), $payload)->assertSessionHasNoErrors();
        $this->assertFalse((bool) $vendor->fresh()->allow_bill_before_receipt);

        // The company may.
        $this->signIn(User::findOrFail(self::COMPANY));
        $this->put(route('account.vendors.update', $vendor), $payload)->assertSessionHasNoErrors();
        $this->assertTrue((bool) $vendor->fresh()->allow_bill_before_receipt);
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_id', $vendor->id)->where('action', 'changed')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertStringContainsString('allow_bill_before_receipt', (string) $audit->new_values);
    }
}
