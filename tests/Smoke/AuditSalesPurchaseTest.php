<?php

namespace Tests\Smoke;

use App\Models\AuditLog;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReturn;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceReturn;
use App\Models\SalesProposal;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Workdo\Account\Models\CreditNote;
use Workdo\Account\Models\CreditNoteApplication;
use Workdo\Account\Models\CustomerPayment;
use Workdo\Account\Models\CustomerPaymentAllocation;
use Workdo\Account\Models\DebitNote;
use Workdo\Account\Models\DebitNoteApplication;
use Workdo\Account\Models\VendorPayment;
use Workdo\Account\Models\VendorPaymentAllocation;
use Workdo\PurchaseOrder\Models\PurchaseOrder;
use Workdo\PurchaseOrder\Services\PurchaseOrderToInvoiceService;
use Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;
use Workdo\Retainer\Models\RetainerPaymentAllocation;
use Workdo\Retainer\Models\SalesRetainer;
use Workdo\Retainer\Models\SalesRetainerPayment;

/** Every sales and purchase action, sent through its real route, leaves the right audit record. */
class AuditSalesPurchaseTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private int $lastId;

    private int $customer;

    private int $vendor;

    private int $bank;

    private object $stock;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))])->from('/dashboard');

        $this->customer = DB::table('sales_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('customer_id');
        $this->vendor = DB::table('purchase_invoices')->where('created_by', self::COMPANY)->orderBy('id')->value('vendor_id');
        $this->bank = DB::table('bank_accounts')->where('created_by', self::COMPANY)->whereNotNull('gl_account_id')->whereNull('currency_code')->value('id');
        $this->stock = DB::table('warehouse_stocks')->join('warehouses', 'warehouses.id', '=', 'warehouse_stocks.warehouse_id')
            ->where('warehouses.created_by', self::COMPANY)->where('quantity', '>', 5)->first(['product_id', 'warehouse_id']);
        $this->mark();
    }

    private function mark(): void
    {
        $this->lastId = (int) DB::table('audit_logs')->max('id');
    }

    /** The records since the last call, as "document action". */
    private function recorded(): array
    {
        $logs = AuditLog::where('id', '>', $this->lastId)->orderBy('id')->get();
        $this->assertSame([], $logs->where('company_id', '!=', self::COMPANY)->all());
        $this->assertSame([], $logs->where('source', '!=', 'screen')->all());
        $this->mark();

        return $logs->map(fn ($log) => $log->document_type.' '.$log->action)->sort()->values()->all();
    }

    private function last(string $type): AuditLog
    {
        return AuditLog::where('document_type', $type)->orderByDesc('id')->firstOrFail();
    }

    private function make(string $class, array $values): Model
    {
        $model = (new $class)->forceFill($values + ['creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
        $model->save();

        return $model;
    }

    private function totals(string $status): array
    {
        return ['subtotal' => 100, 'tax_amount' => 5, 'discount_amount' => 0, 'total_amount' => 105, 'status' => $status];
    }

    private function line(array $extra = []): array
    {
        return $extra + ['product_id' => $this->stock->product_id, 'unit_price' => 50, 'tax_percentage' => 5, 'tax_amount' => 5, 'total_amount' => 105];
    }

    private function salesInvoice(string $status): SalesInvoice
    {
        $invoice = $this->make(SalesInvoice::class, $this->totals($status) + ['invoice_date' => now(), 'due_date' => now()->addDays(5), 'customer_id' => $this->customer,
            'warehouse_id' => $this->stock->warehouse_id, 'type' => 'product', 'paid_amount' => 0, 'balance_amount' => 105]);
        $invoice->items()->create($this->line(['quantity' => 2]));

        return $invoice;
    }

    private function bill(string $status): PurchaseInvoice
    {
        $bill = $this->make(PurchaseInvoice::class, $this->totals($status) + ['invoice_date' => now(), 'due_date' => now()->addDays(5), 'vendor_id' => $this->vendor,
            'warehouse_id' => $this->stock->warehouse_id, 'paid_amount' => 0, 'balance_amount' => 105]);
        $bill->items()->create($this->line(['quantity' => 2]));

        return $bill;
    }

    private function note(string $class, string $status): Model
    {
        $note = $this->make($class, $this->totals($status) + ['reason' => 'Test', 'balance_amount' => 105]
            + ($class === CreditNote::class ? ['customer_id' => $this->customer] : ['vendor_id' => $this->vendor]));
        $note->items()->create($this->line(['quantity' => 2]));

        return $note;
    }

    private function invoiceRequest(array $party): array
    {
        $currency = DB::table('sales_invoices')->where('created_by', self::COMPANY)->whereNotNull('base_currency_code')->value('base_currency_code')
            ?: company_setting('defaultCurrency', self::COMPANY);

        return $party + ['invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(5)->toDateString(), 'currency_code' => $currency, 'exchange_rate' => 1,
            'warehouse_id' => $this->stock->warehouse_id, 'notes' => 'Audit request',
            'items' => [['product_id' => $this->stock->product_id, 'quantity' => 1, 'unit_price' => 40, 'tax_percentage' => 0]]];
    }

    private function ok($response)
    {
        $response->assertSessionHasNoErrors();
        $response->assertSessionHas('success');
        $this->forgetMessages();

        return $response;
    }

    /** The messages of one request must not be taken for those of the next. */
    private function forgetMessages(): void
    {
        session()->forget(['success', 'error', 'errors']);
    }

    public function test_sales_invoice_actions(): void
    {
        $this->ok($this->post(route('sales-invoices.store'), $this->invoiceRequest(['customer_id' => $this->customer, 'type' => 'product'])));
        $this->assertSame(['sales_invoice created'], $this->recorded());
        $this->assertCount(1, $this->last('sales_invoice')->new_values['items']);

        $invoice = $this->salesInvoice('draft');
        $this->ok($this->put(route('sales-invoices.update', $invoice), $this->invoiceRequest(['customer_id' => $this->customer, 'type' => 'product'])));
        $this->assertSame(['sales_invoice changed'], $this->recorded());
        $log = $this->last('sales_invoice');
        $this->assertEquals([2, 1], [$log->old_values['items'][0]['quantity'], $log->new_values['items'][0]['quantity']]);
        $this->assertSame('Audit request', $log->new_values['notes']);

        $this->ok($this->post(route('sales-invoices.duplicate', $invoice)));
        $this->assertSame(['sales_invoice created'], $this->recorded());

        $this->ok($this->post(route('sales-invoices.post', $invoice)));
        $this->assertSame(['sales_invoice posted'], $this->recorded());
        $this->assertSame([['status' => 'draft'], ['status' => 'posted']], [$this->last('sales_invoice')->old_values, $this->last('sales_invoice')->new_values]);

        $this->ok($this->post(route('sales-invoices.revert-to-draft', $invoice), ['reason' => 'Audit test reason', 'confirmation' => $invoice->fresh()->invoice_number]));
        $this->assertSame(['sales_invoice reverted_to_draft'], $this->recorded());

        $this->ok($this->delete(route('sales-invoices.destroy', $invoice)));
        $this->assertSame(['sales_invoice deleted'], $this->recorded());
        $this->assertNotEmpty($this->last('sales_invoice')->old_values['items']);
    }

    public function test_purchase_bill_actions(): void
    {
        $this->ok($this->post(route('purchase-invoices.store'), $this->invoiceRequest(['vendor_id' => $this->vendor])));
        $this->assertSame(['purchase_invoice created'], $this->recorded());

        $bill = $this->bill('draft');
        $this->ok($this->put(route('purchase-invoices.update', $bill), $this->invoiceRequest(['vendor_id' => $this->vendor])));
        $this->assertSame(['purchase_invoice changed'], $this->recorded());

        $this->ok($this->post(route('purchase-invoices.post', $bill)));
        $this->ok($this->post(route('purchase-invoices.revert-to-draft', $bill), ['reason' => 'Audit test reason', 'confirmation' => $bill->fresh()->invoice_number]));
        $this->ok($this->delete(route('purchase-invoices.destroy', $bill)));
        $this->assertSame(['purchase_invoice deleted', 'purchase_invoice posted', 'purchase_invoice reverted_to_draft'], $this->recorded());
    }

    public function test_return_actions(): void
    {
        foreach (['sales' => SalesInvoiceReturn::class, 'purchase' => PurchaseReturn::class] as $kind => $class) {
            $source = $kind === 'sales' ? $this->salesInvoice('posted') : $this->bill('posted');
            $party = $kind === 'sales' ? ['customer_id' => $this->customer] : ['vendor_id' => $this->vendor];
            $note = $kind === 'sales' ? 'credit_note' : 'debit_note';

            $this->ok($this->post(route("{$kind}-returns.store"), $party + ['return_date' => now()->toDateString(), 'warehouse_id' => $this->stock->warehouse_id,
                'original_invoice_id' => $source->id, 'reason' => 'defective', 'items' => [['product_id' => $this->stock->product_id,
                    'original_invoice_item_id' => $source->items()->value('id'), 'return_quantity' => 1, 'unit_price' => 50]]]));
            $this->assertSame(["{$kind}_return created"], $this->recorded());
            $return = $class::where('original_invoice_id', $source->id)->firstOrFail();

            $this->ok($this->post(route("{$kind}-returns.approve", $return)));
            $this->assertSame(["{$note} created", "{$kind}_return approved"], $this->recorded());
            $this->assertCount(1, $this->last($note)->new_values['items']);

            $this->ok($this->post(route("{$kind}-returns.complete", $return)));
            $this->assertSame(["{$kind}_return completed"], $this->recorded());

            $draft = $this->make($class, $this->totals('draft') + $party + ['return_date' => now(), 'original_invoice_id' => $source->id, 'reason' => 'defective']);
            $this->ok($this->delete(route("{$kind}-returns.destroy", $draft)));
            $this->assertSame(["{$kind}_return deleted"], $this->recorded());
        }
    }

    public function test_credit_and_debit_note_actions(): void
    {
        foreach (['credit' => CreditNote::class, 'debit' => DebitNote::class] as $kind => $class) {
            $this->ok($this->post(route("account.{$kind}-notes.store"), ["{$kind}_note_date" => now()->toDateString(), 'reason' => 'Audit note', 'currency_code' => $this->invoiceRequest([])['currency_code'],
                'exchange_rate' => 1, 'items' => [['product_id' => $this->stock->product_id, 'quantity' => 1, 'unit_price' => 10]]]
                + ($kind === 'credit' ? ['customer_id' => $this->customer] : ['vendor_id' => $this->vendor])));
            $this->assertSame(["{$kind}_note created"], $this->recorded());

            $this->ok($this->post(route("account.{$kind}-notes.approve", $this->note($class, 'draft'))));
            $this->assertSame(["{$kind}_note approved"], $this->recorded());
            $this->assertEquals(self::COMPANY, $this->last("{$kind}_note")->new_values['approved_by']);

            $this->ok($this->delete(route("account.{$kind}-notes.destroy", $this->note($class, 'draft'))));
            $this->assertSame(["{$kind}_note deleted"], $this->recorded());
        }
    }

    public function test_payment_actions(): void
    {
        $sides = [
            'customer' => [CustomerPayment::class, CustomerPaymentAllocation::class, CreditNoteApplication::class, CreditNote::class, 'sales_invoice', 'credit_note', 'patch'],
            'vendor' => [VendorPayment::class, VendorPaymentAllocation::class, DebitNoteApplication::class, DebitNote::class, 'purchase_invoice', 'debit_note', 'post'],
        ];
        foreach ($sides as $kind => [$class, $allocation, $application, $noteClass, $document, $note, $method]) {
            $party = ["{$kind}_id" => $kind === 'customer' ? $this->customer : $this->vendor];
            $source = $kind === 'customer' ? $this->salesInvoice('posted') : $this->bill('posted');

            $this->ok($this->post(route("account.{$kind}-payments.store"), $party + ['payment_date' => now()->toDateString(), 'payment_mode' => 'bank_transfer',
                'bank_account_id' => $this->bank, 'payment_amount' => 30, 'currency_code' => $this->invoiceRequest([])['currency_code'], 'exchange_rate' => 1,
                'allocations' => [['invoice_id' => $source->id, 'amount' => 30]]]));
            $this->assertSame(["{$kind}_payment created"], $this->recorded());
            $this->assertEquals(30, $this->last("{$kind}_payment")->new_values['allocations'][0]['allocated_amount']);

            $pending = function () use ($class, $allocation, $party, $source) {
                $payment = $this->make($class, $party + ['payment_date' => now(), 'bank_account_id' => $this->bank, 'payment_amount' => 40, 'status' => 'pending']);
                (new $allocation)->forceFill(['payment_id' => $payment->id, 'invoice_id' => $source->id, 'allocated_amount' => 50])->save();

                return $payment;
            };
            $payment = $pending();
            $applied = $this->note($noteClass, 'approved');
            $this->make($application, ["{$note}_id" => $applied->id, 'payment_id' => $payment->id, 'applied_amount' => 10, 'application_date' => now()]);
            $this->ok($this->{$method}(route("account.{$kind}-payments.update-status", $payment), ['status' => 'cleared']));
            $expected = ["{$document} payment_applied", "{$kind}_payment cleared", "{$note} applied"];
            sort($expected);
            $this->assertSame($expected, $this->recorded());
            $this->assertEquals([0, 50, 'partial'], [$this->last($document)->old_values['paid_amount'], $this->last($document)->new_values['paid_amount'], $this->last($document)->new_values['status']]);

            $this->ok($this->{$method}(route("account.{$kind}-payments.update-status", $pending()), ['status' => 'cancelled']));
            $this->ok($this->delete(route("account.{$kind}-payments.destroy", $pending())));
            $this->assertSame(["{$kind}_payment cancelled", "{$kind}_payment deleted"], $this->recorded());
        }
    }

    public function test_a_customer_deposit_is_recorded_on_the_payment_and_the_invoice(): void
    {
        $payment = $this->make(CustomerPayment::class, ['customer_id' => $this->customer, 'payment_date' => now(), 'bank_account_id' => $this->bank,
            'payment_amount' => 60, 'base_amount' => 60, 'exchange_rate' => 1, 'status' => 'cleared']);

        $this->ok($this->post(route('account.customer-payments.apply-deposit', $payment), ['invoice_id' => $this->salesInvoice('posted')->id, 'amount' => 20]));

        $this->assertSame(['customer_payment deposit_applied', 'sales_invoice payment_applied'], $this->recorded());
    }

    private function retainer(string $status, array $extra = []): SalesRetainer
    {
        $retainer = $this->make(SalesRetainer::class, $extra + $this->totals($status) + ['retainer_date' => now(), 'due_date' => now()->addDays(5),
            'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id, 'paid_amount' => 0, 'balance_amount' => 105]);
        $retainer->items()->create($this->line(['quantity' => 2]));

        return $retainer;
    }

    public function test_retainer_actions(): void
    {
        $request = ['retainer_date' => now()->toDateString(), 'invoice_date' => now()->toDateString(), 'due_date' => now()->addDays(5)->toDateString(), 'customer_id' => $this->customer,
            'warehouse_id' => $this->stock->warehouse_id, 'items' => [['product_id' => $this->stock->product_id, 'quantity' => 1, 'unit_price' => 40]]];
        $this->ok($this->post(route('retainers.store'), $request));
        $this->assertSame(['retainer created'], $this->recorded());

        $retainer = $this->retainer('draft');
        $this->ok($this->put(route('retainers.update', $retainer), $request));
        $this->ok($this->post(route('retainers.duplicate', $retainer)));
        $this->ok($this->post(route('retainers.sent', $retainer)));
        $this->ok($this->post(route('retainers.accept', $retainer)));
        $this->assertSame(['retainer accepted', 'retainer changed', 'retainer created', 'retainer sent'], $this->recorded());
        $this->ok($this->post(route('retainers.reject', $this->retainer('sent'))));
        $this->ok($this->delete(route('retainers.destroy', $this->retainer('draft'))));
        $this->assertSame(['retainer deleted', 'retainer rejected'], $this->recorded());

        $this->ok($this->post(route('retainer-payments.store'), ['payment_date' => now()->toDateString(), 'customer_id' => $this->customer, 'bank_account_id' => $this->bank,
            'payment_amount' => 10, 'allocations' => [['retainer_id' => $retainer->id, 'amount' => 10]]]));
        $this->assertSame(['retainer_payment created'], $this->recorded());
        $payment = SalesRetainerPayment::whereHas('allocations', fn ($query) => $query->where('retainer_id', $retainer->id))->firstOrFail();
        $this->ok($this->patch(route('retainer-payments.update-status', $payment), ['status' => 'cleared']));
        $this->assertSame(['retainer payment_applied', 'retainer_payment cleared'], $this->recorded());

        $this->ok($this->post(route('retainers.convert-to-invoice', $retainer)));
        $this->assertSame(['retainer converted_to_invoice', 'sales_invoice created'], $this->recorded());

        $waiting = $this->make(SalesRetainerPayment::class, ['payment_date' => now(), 'customer_id' => $this->customer, 'bank_account_id' => $this->bank, 'payment_amount' => 5, 'status' => 'pending']);
        $this->make(RetainerPaymentAllocation::class, ['payment_id' => $waiting->id, 'retainer_id' => $retainer->id, 'allocated_amount' => 5]);
        $this->ok($this->delete(route('retainer-payments.destroy', $waiting)));
        $this->assertSame(['retainer_payment deleted'], $this->recorded());
    }

    public function test_invoices_made_from_a_proposal_and_a_schedule(): void
    {
        $proposal = $this->make(SalesProposal::class, $this->totals('accepted') + ['proposal_date' => now(), 'due_date' => now()->addDays(5),
            'customer_id' => $this->customer, 'warehouse_id' => $this->stock->warehouse_id, 'type' => 'product']);
        $proposal->items()->create($this->line(['quantity' => 2]));
        $this->ok($this->post(route('sales-proposals.convert-to-invoice', $proposal)));
        $this->assertSame(['sales_invoice created'], $this->recorded());
        $this->assertCount(1, $this->last('sales_invoice')->new_values['items']);

        foreach (['sales' => $this->salesInvoice('posted'), 'purchase' => $this->bill('posted')] as $type => $original) {
            $schedule = $this->make(RecurringSalesPurchaseInvoice::class, ['invoice_id' => $original->id, 'invoice_type' => $type, 'recurring_duration' => 1, 'cycles' => 3,
                'pending_cycle' => 2, 'count' => 1, 'day_type' => 'month', 'modify_date' => today(), 'modify_due_date' => today()->addDays(5)]);
            app(RecurringScheduleService::class)->generate($schedule->id);
            $this->assertSame("{$type}_invoice", AuditLog::where('id', '>', $this->lastId)->sole()->document_type);
            $this->mark();
        }
    }

    public function test_a_bill_made_from_a_purchase_order(): void
    {
        $order = $this->make(PurchaseOrder::class, ['purchase_order_number' => 'PO-AUDIT-1', 'vendor_id' => $this->vendor, 'warehouse_id' => $this->stock->warehouse_id,
            'order_date' => now(), 'currency_code' => $this->invoiceRequest([])['currency_code'], 'exchange_rate' => 1, 'order_status' => 'issued', 'subtotal' => 100, 'total_amount' => 100]);
        $item = $order->items()->make()->forceFill(['product_id' => $this->stock->product_id, 'item_name' => 'Audit', 'quantity' => 2, 'unit_price' => 50, 'subtotal' => 100,
            'discount_type' => 'percentage', 'discount_value' => 0, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 100]);
        $item->save();

        app(PurchaseOrderToInvoiceService::class)->convert($order, [$item->id => 2], self::COMPANY);

        $log = AuditLog::where('id', '>', $this->lastId)->sole();
        $this->assertSame(['purchase_invoice', 'created', '100.00'], [$log->document_type, $log->action, $log->new_values['total_amount']]);
        $this->assertCount(1, $log->new_values['items']);
    }

    public function test_each_line_of_a_note_from_a_return_keeps_its_own_tax(): void
    {
        foreach (['sales' => [SalesInvoiceReturn::class, CreditNote::class], 'purchase' => [PurchaseReturn::class, DebitNote::class]] as $kind => [$class, $noteClass]) {
            $source = $kind === 'sales' ? $this->salesInvoice('posted') : $this->bill('posted');
            $return = $this->make($class, $this->totals('draft') + ['return_date' => now(), 'original_invoice_id' => $source->id, 'reason' => 'defective']
                + ($kind === 'sales' ? ['customer_id' => $this->customer] : ['vendor_id' => $this->vendor]));
            foreach (['VAT A', 'VAT B'] as $tax) {
                $return->items()->create($this->line(['original_quantity' => 2, 'return_quantity' => 1]))->taxes()->create(['tax_name' => $tax, 'tax_rate' => 5]);
            }

            $this->ok($this->post(route("{$kind}-returns.approve", $return)));

            $taxes = $noteClass::where('return_id', $return->id)->sole()->items()->orderBy('id')->get()->map(fn ($item) => $item->taxes->pluck('tax_name')->all())->all();
            $this->assertSame([['VAT A'], ['VAT B']], $taxes, $kind);
        }
    }

    /** Editing a bill deletes its lines and writes them again: a failure must bring the old lines back. */
    public function test_a_failed_record_undoes_the_action(): void
    {
        $bill = $this->bill('draft');
        $posted = $this->salesInvoice('draft');
        $journals = DB::table('journal_entries')->count();
        $bills = DB::table('purchase_invoices')->count();
        AuditLog::creating(fn () => throw new \RuntimeException('Audit stopped on purpose'));

        $this->put(route('purchase-invoices.update', $bill), $this->invoiceRequest(['vendor_id' => $this->vendor]));
        $this->post(route('purchase-invoices.store'), $this->invoiceRequest(['vendor_id' => $this->vendor]));
        $this->post(route('sales-invoices.post', $posted));
        $this->delete(route('sales-invoices.destroy', $posted));

        $this->assertEquals(2, $bill->items()->sole()->quantity);
        $this->assertNull($bill->fresh()->notes);
        $this->assertSame($bills, DB::table('purchase_invoices')->count());
        $this->assertSame('draft', $posted->fresh()->status);
        $this->assertSame($journals, DB::table('journal_entries')->count());
    }

    public function test_an_action_is_refused_when_another_request_was_faster(): void
    {
        $bill = $this->bill('draft');
        $changed = false;
        PurchaseInvoice::retrieved(function ($model) use ($bill, &$changed) {
            if (!$changed && $model->id === $bill->id) {
                $changed = true;
                DB::table('purchase_invoices')->where('id', $bill->id)->update(['status' => 'posted']);
            }
        });

        $this->put(route('purchase-invoices.update', $bill), $this->invoiceRequest(['vendor_id' => $this->vendor]))->assertSessionHas('error');

        $this->assertTrue($changed);
        $this->assertEquals(2, $bill->items()->sole()->quantity);
        $this->assertSame([], $this->recorded());
    }
}
