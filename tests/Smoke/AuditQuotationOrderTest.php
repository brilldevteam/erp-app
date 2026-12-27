<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Workdo\Account\Services\DeletionGuard;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\Quotation\Models\QuotationSalesperson;
use Workdo\Quotation\Models\SalesQuotation;

/** Every quotation, salesperson and purchase order action, sent through its real route, leaves the right audit record. */
class AuditQuotationOrderTest extends TestCase
{
    use AuditAssertions;
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $customer;

    private int $vendor;

    private QuotationSalesperson $salesperson;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->signInAsCompany();
        $this->customer = DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('customer_id');
        $this->vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('vendor_id');
        $this->salesperson = QuotationSalesperson::forceCreate(['name' => 'Audit Seller', 'is_active' => true, 'created_by' => self::COMPANY]);
    }

    private function money(): array
    {
        return ['currency_code' => DB::table('sales_invoices')->where('created_by', self::COMPANY)->whereNotNull('base_currency_code')->value('base_currency_code')
            ?: company_setting('defaultCurrency', self::COMPANY), 'exchange_rate' => 1];
    }

    private function quotationRequest(int $price = 40): array
    {
        return $this->money() + ['type' => 'service', 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-20', 'customer_id' => $this->customer,
            'salesperson_id' => $this->salesperson->id, 'terms' => 'Audit terms', 'items' => [['item_name' => 'Audit design', 'quantity' => 2, 'unit_price' => $price]]];
    }

    private function quotation(string $status, array $values = []): SalesQuotation
    {
        $quotation = $this->make(SalesQuotation::class, $values + $this->money() + ['type' => 'service', 'quotation_date' => '2026-12-01', 'due_date' => '2026-12-31',
            'customer_id' => $this->customer, 'salesperson_id' => $this->salesperson->id, 'status' => $status, 'subtotal' => 100, 'total_amount' => 100, 'base_amount' => 100]);
        $quotation->items()->create(['item_name' => 'Audit design', 'quantity' => 1, 'unit_price' => 100]);

        return $quotation;
    }

    private function orderRequest(int $price = 50): array
    {
        return $this->money() + ['vendor_id' => $this->vendor, 'order_date' => '2026-12-01', 'document_discount_type' => 'fixed',
            'items' => [['item_name' => 'Audit paper', 'quantity' => 4, 'unit_price' => $price, 'discount_type' => 'percentage', 'taxes' => [['tax_name' => 'VAT', 'tax_rate' => 5]]]]];
    }

    public function test_quotation_from_the_first_save_to_the_invoice(): void
    {
        $this->ok($this->post(route('quotations.store'), $this->quotationRequest()));
        $this->assertSame(['quotation created'], $this->recorded());
        $log = $this->last('quotation');
        $quotation = SalesQuotation::findOrFail($log->document_id);
        $this->assertSame([self::COMPANY, $quotation->quotation_number, '80.00', 'Audit design'],
            [(int) $log->user_id, $log->document_number, $log->new_values['total_amount'], $log->new_values['items'][0]['item_name']]);
        $this->assertSame('Audit Seller', $log->labels['salesperson_id'][$this->salesperson->id]);

        $this->ok($this->put(route('quotations.update', $quotation), $this->quotationRequest(60)));
        $this->assertSame(['quotation changed'], $this->recorded());
        $log = $this->last('quotation');
        $this->assertSame(['80.00', '120.00'], [$log->old_values['total_amount'], $log->new_values['total_amount']]);
        $this->assertSame(['40.00', '60.00'], [$log->old_values['items'][0]['unit_price'], $log->new_values['items'][0]['unit_price']]);
        // The same values again: the lines are saved anew, with the same content.
        $this->checkFailure = false;
        $this->ok($this->put(route('quotations.update', $quotation), $this->quotationRequest(60)));
        $this->assertSame([], $this->recorded());
        $this->checkFailure = true;

        $this->ok($this->post(route('quotations.sent', $quotation)));
        $this->assertSame(['quotation sent'], $this->recorded());
        $this->put(route('quotations.update', $quotation), $this->quotationRequest(70))->assertSessionHas('error');
        $this->forgetMessages();
        $this->ok($this->post(route('quotations.approve', $quotation)));
        $this->assertSame(['quotation accepted'], $this->recorded());
        $this->assertSame([['status' => 'sent'], ['status' => 'accepted']], [$this->last('quotation')->old_values, $this->last('quotation')->new_values]);

        $this->ok($this->put(route('quotations.update', $quotation), $this->quotationRequest(90) + ['is_creating_revision' => true]));
        $this->assertSame(['quotation created'], $this->recorded());
        $this->assertEquals([$quotation->id, 2], [$this->last('quotation')->new_values['parent_quotation_id'], $this->last('quotation')->new_values['revision_number']]);
        $this->assertSame($quotation->quotation_number, $this->last('quotation')->labels['parent_quotation_id'][$quotation->id]);
        $this->ok($this->post(route('quotations.duplicate', $quotation)));
        $this->assertSame(['quotation created'], $this->recorded());
        $this->assertCount(1, $this->last('quotation')->new_values['items']);

        $this->ok($this->post(route('sales-invoices.store'), $this->quotationRequest(60) + ['quotation_id' => $quotation->id]));
        $this->assertSame(['quotation converted_to_invoice', 'sales_invoice created'], $this->recorded());
        $this->assertEquals(1, $this->last('quotation')->new_values['converted_to_invoice']);

        // The database used to delete the quotation together with the draft invoice.
        $this->ok($this->delete(route('sales-invoices.destroy', $quotation->fresh()->invoice_id)));
        $this->assertSame(['quotation conversion_undone', 'sales_invoice deleted'], $this->recorded());
        $this->assertTrue($quotation->fresh()->canConvertToInvoice());
        $this->ok($this->post(route('sales-invoices.store'), $this->quotationRequest(60) + ['quotation_id' => $quotation->id]));
        $this->assertSame(['quotation converted_to_invoice', 'sales_invoice created'], $this->recorded());
    }

    public function test_quotation_rejected_and_deleted(): void
    {
        $quotation = $this->quotation('sent');
        $this->ok($this->post(route('quotations.reject', $quotation)));
        $this->assertSame(['quotation rejected'], $this->recorded());
        $this->post(route('quotations.approve', $quotation))->assertSessionHas('error');
        $this->delete(route('quotations.destroy', $quotation))->assertSessionHas('error');
        $this->assertSame([], $this->recorded());
        $this->forgetMessages();

        $draft = $this->quotation('draft');
        $this->ok($this->delete(route('quotations.destroy', $draft)));
        $this->assertSame(['quotation deleted'], $this->recorded());
        $log = $this->last('quotation');
        $this->assertSame([$draft->quotation_number, '100.00', 'Audit design', null], [$log->document_number, $log->old_values['total_amount'], $log->old_values['items'][0]['item_name'], $log->new_values]);
    }

    public function test_a_login_with_quotations_or_orders_is_not_deleted(): void
    {
        foreach (['client' => 'customer_id', 'vendor' => 'vendor_id'] as $type => $column) {
            $person = User::forceCreate(['name' => 'Audit', 'email' => "audit-{$type}@example.test", 'password' => 'x', 'type' => $type, 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY]);
            $document = $type === 'client' ? $this->quotation('sent', [$column => $person->id])
                : $this->make(PurchaseOrder::class, $this->money() + ['purchase_order_number' => 'PO-AUDIT', $column => $person->id, 'order_date' => now()]);
            $this->assertStringContainsString('quotations or purchase orders', (string) app(DeletionGuard::class)->deleteUser($person));
            $this->assertNotNull($document->fresh());
        }
    }

    public function test_salespersons(): void
    {
        $this->postJson(route('quotation-salespersons.store'), ['name' => 'Audit New', 'email' => 'audit.seller@example.test'])->assertCreated();
        $this->assertSame(['salesperson created'], $this->recorded());
        $this->putJson(route('quotation-salespersons.update', $this->salesperson), ['name' => 'Audit Renamed'])->assertOk();
        $this->assertSame(['salesperson changed'], $this->recorded());
        $this->patchJson(route('quotation-salespersons.toggle', $this->salesperson))->assertOk();
        $this->assertSame(['salesperson changed'], $this->recorded());

        $quotation = $this->quotation('sent');
        $this->deleteJson(route('quotation-salespersons.destroy', $this->salesperson))->assertOk();
        $this->assertSame(['quotation changed', 'salesperson deleted'], $this->recorded());
        $this->assertEquals([$quotation->id, ['salesperson_id' => null]], [$this->last('quotation')->document_id, $this->last('quotation')->new_values]);
    }

    public function test_purchase_order_from_the_first_save_to_the_bills(): void
    {
        $this->ok($this->post(route('purchase-orders.store'), $this->orderRequest() + ['attachments' => [UploadedFile::fake()->create('offer.pdf', 5, 'application/pdf')]]));
        $this->assertSame(['purchase_order created'], $this->recorded());
        $log = $this->last('purchase_order');
        $order = PurchaseOrder::findOrFail($log->document_id);
        $this->assertSame([$order->purchase_order_number, '210.00', ['offer.pdf'], 'draft'],
            [$log->document_number, $log->new_values['total_amount'], $log->new_values['attachments'], $log->new_values['order_status']]);
        // The first request of the test fails on purpose: its uploaded file is taken away again.
        $this->assertCount(1, Storage::disk('public')->allFiles());

        $this->ok($this->put(route('purchase-orders.update', $order), $this->orderRequest(60)));
        $this->assertSame(['purchase_order changed'], $this->recorded());
        $this->assertSame(['210.00', '252.00'], [$this->last('purchase_order')->old_values['total_amount'], $this->last('purchase_order')->new_values['total_amount']]);
        $this->ok($this->delete(route('purchase-orders.attachments.destroy', [$order, $order->attachments()->sole()])));
        $this->assertSame(['purchase_order changed'], $this->recorded());
        $this->assertSame([['attachments' => ['offer.pdf']], []], [$this->last('purchase_order')->old_values, Storage::disk('public')->allFiles()]);

        foreach (['submit' => 'submitted', 'approve' => 'approved', 'issue' => 'issued'] as $action => $recorded) {
            $this->ok($this->post(route('purchase-orders.workflow', [$order, $action]), ['comment' => 'Audit comment']));
            $this->assertSame(["purchase_order {$recorded}"], $this->recorded());
        }
        $this->put(route('purchase-orders.update', $order), $this->orderRequest(70))->assertStatus(422);
        $this->assertSame([], $this->recorded());

        // Three bills: the second leaves the billing status as it is and is still recorded.
        $item = $order->items()->sole();
        foreach ([1, 1, 2] as $quantity) {
            $this->ok($this->post(route('purchase-orders.convert', $order), ['quantities' => [$item->id => $quantity]]));
            $this->assertSame(['purchase_invoice created', 'purchase_order converted_to_invoice'], $this->recorded());
            $this->assertSame([$this->last('purchase_invoice')->document_number], $this->last('purchase_order')->new_values['bills']);
        }
        $this->assertSame('billed', $order->fresh()->billing_status);

        $bill = PurchaseInvoice::findOrFail($this->last('purchase_invoice')->document_id);
        $this->ok($this->delete(route('purchase-invoices.destroy', $bill)));
        $this->assertSame(['purchase_invoice deleted', 'purchase_order changed'], $this->recorded());
        $log = $this->last('purchase_order');
        $this->assertSame([[$bill->invoice_number], 'partially_billed'], [$log->old_values['bills'], $log->new_values['billing_status']]);
        $this->ok($this->post(route('purchase-orders.convert', $order), ['quantities' => [$item->id => 2]]));
        $this->mark();
        $this->ok($this->post(route('purchase-orders.workflow', [$order, 'close'])));
        $this->assertSame(['purchase_order closed'], $this->recorded());
    }

    public function test_a_partly_billed_order_is_closed_early_only_with_the_permission(): void
    {
        $order = $this->make(PurchaseOrder::class, $this->money() + ['purchase_order_number' => 'PO-AUDIT', 'vendor_id' => $this->vendor, 'order_date' => now(),
            'order_status' => 'issued', 'billing_status' => 'partially_billed']);
        $route = route('purchase-orders.workflow', [$order, 'close']);
        $this->post($route)->assertSessionHasErrors('status');
        $this->forgetMessages();
        $roles = User::findOrFail(self::COMPANY)->roles;
        $roles->each->revokePermissionTo('close-early-purchase-orders');
        $this->actingAs(User::findOrFail(self::COMPANY));
        $this->post($route, ['early_close' => true])->assertForbidden();
        $this->assertSame('issued', $order->fresh()->order_status);

        $roles->first()->givePermissionTo('close-early-purchase-orders');
        $this->actingAs(User::findOrFail(self::COMPANY));
        $this->ok($this->post($route, ['early_close' => true]));
        $this->assertSame(['purchase_order closed'], $this->recorded());
        $this->assertSame('closed', $order->fresh()->order_status);
    }

    public function test_purchase_order_rejected_cancelled_and_deleted(): void
    {
        foreach (['reject' => 'rejected', 'cancel' => 'cancelled'] as $action => $recorded) {
            $this->ok($this->post(route('purchase-orders.store'), $this->orderRequest()));
            $order = PurchaseOrder::findOrFail($this->last('purchase_order')->document_id);
            $this->ok($this->post(route('purchase-orders.workflow', [$order, 'submit'])));
            $this->mark();
            $this->ok($this->post(route('purchase-orders.workflow', [$order, $action]), ['comment' => 'Too expensive']));
            $this->assertSame(["purchase_order {$recorded}"], $this->recorded());
            if ($action === 'reject') {
                $this->assertSame([['status' => 'rejected', 'comment' => 'Too expensive']], $this->last('purchase_order')->new_values['approvals']);
            }
        }
        $this->ok($this->delete(route('purchase-orders.destroy', $order)));
        $this->assertSame(['purchase_order deleted'], $this->recorded());
        $this->assertSame([$order->purchase_order_number, '210.00', null], [$this->last('purchase_order')->document_number, $this->last('purchase_order')->old_values['total_amount'], $this->last('purchase_order')->new_values]);
        $this->assertSoftDeleted($order);
    }
}
