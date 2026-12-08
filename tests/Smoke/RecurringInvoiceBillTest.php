<?php

namespace Tests\Smoke;

use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesInvoiceItemTax;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;
use Workdo\RecurringInvoiceBill\Models\RecurringSalesPurchaseInvoice;
use Workdo\RecurringInvoiceBill\Services\RecurringScheduleService;

/** Recurring invoices and bills: the schedule and the drafts the daily run creates. */
class RecurringInvoiceBillTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private User $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = User::findOrFail(self::COMPANY);
        User::whereKey(self::COMPANY)->update(['plan_expire_date' => now()->addYear()]);
        $superadmin = User::where('type', 'superadmin')->first();
        $this->actingAs($superadmin);
        setSetting('recurring_sales_purchase_invoices', 'on', $superadmin->id);
        setSetting('recurring_sales_purchase_invoices', 'on', self::COMPANY);
        $this->actingAs($this->company);
        // The local copy must not create drafts for real schedules during the test.
        RecurringSalesPurchaseInvoice::query()->delete();
    }

    private function invoice(array $values = []): SalesInvoice
    {
        $invoice = new SalesInvoice();
        $invoice->forceFill(array_merge(['invoice_number' => 'SI-T-' . uniqid(), 'type' => 'service', 'invoice_date' => '2026-01-31', 'due_date' => '2026-02-15',
            'customer_id' => self::COMPANY, 'status' => 'draft', 'subtotal' => 100, 'tax_amount' => 5, 'discount_amount' => 0, 'total_amount' => 105, 'paid_amount' => 0, 'balance_amount' => 105,
            'base_amount' => 105, 'currency_code' => 'QAR', 'exchange_rate' => 1, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY], $values))->save();
        $item = (new SalesInvoiceItem())->forceFill(['invoice_id' => $invoice->id, 'item_name' => 'Design', 'description' => '', 'discount_type' => 'percentage', 'quantity' => 1, 'unit_price' => 100, 'tax_percentage' => 5]);
        $item->save();
        (new SalesInvoiceItemTax())->forceFill(['item_id' => $item->id, 'tax_name' => 'VAT', 'tax_rate' => 5])->save();

        return $invoice->fresh();
    }

    private function save($invoice, array $input, string $type = 'sales'): ?RecurringSalesPurchaseInvoice
    {
        app(RecurringScheduleService::class)->save(new Request($input), $invoice, $type);

        return RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)->where('invoice_type', $type)->first();
    }

    /** Like the real daily run: nobody is signed in. */
    private function runDaily(): void
    {
        Auth::logout();
        $this->artisan('recurring:sales-purchase-invoices')->assertSuccessful();
        $this->actingAs($this->company);
    }

    public function test_the_daily_run_creates_a_clean_draft(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, ['recurring_duration' => '1 month', 'cycles' => 2]);
        $invoice->forceFill(['status' => 'paid', 'paid_amount' => 105, 'balance_amount' => 0])->save();

        $this->runDaily();

        $schedule = RecurringSalesPurchaseInvoice::where('invoice_id', $invoice->id)->first();
        $new      = SalesInvoice::with('items.taxes')->findOrFail($schedule->duplicateIds()[0]);
        $this->assertNotSame($invoice->invoice_number, $new->invoice_number);
        $this->assertSame(['draft', '0.00', '105.00'], [$new->status, $new->paid_amount, $new->balance_amount]);
        $this->assertSame(['2026-02-28', '2026-03-15'], [$new->invoice_date->format('Y-m-d'), $new->due_date->format('Y-m-d')]);
        $this->assertSame('VAT', $new->items[0]->taxes[0]->tax_name);
        $this->assertSame(1, $schedule->pending_cycle);
        $this->assertSame('2026-03-31', $schedule->modify_date->format('Y-m-d'));

        $this->runDaily();
        $this->runDaily();
        $this->assertCount(2, $schedule->fresh()->duplicateIds());
    }

    public function test_a_bill_copy_does_not_keep_the_vendor_number_or_debit_notes(): void
    {
        $bill = new PurchaseInvoice();
        $bill->forceFill(['invoice_number' => 'PI-T-' . uniqid(), 'supplier_invoice_number' => 'V-1', 'invoice_date' => '2026-01-01', 'due_date' => '2026-01-10', 'vendor_id' => self::COMPANY,
            'status' => 'posted', 'subtotal' => 50, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => 50, 'paid_amount' => 10, 'debit_note_applied' => 5, 'balance_amount' => 35,
            'currency_code' => 'QAR', 'exchange_rate' => 1, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY])->save();
        (new PurchaseInvoiceItem())->forceFill(['invoice_id' => $bill->id, 'item_name' => 'Rent', 'quantity' => 1, 'unit_price' => 50])->save();
        $this->save($bill->fresh(), ['recurring_duration' => '1 week', 'cycles' => 1], 'purchase');

        $this->runDaily();

        $new = PurchaseInvoice::with('items')->findOrFail(RecurringSalesPurchaseInvoice::where('invoice_id', $bill->id)->first()->duplicateIds()[0]);
        $this->assertNull($new->supplier_invoice_number);
        $this->assertSame(['draft', '0.00', '0.00', '50.00'], [$new->status, $new->paid_amount, $new->debit_note_applied, $new->balance_amount]);
        $this->assertCount(1, $new->items);
    }

    public function test_the_run_skips_companies_with_the_switch_off_or_an_expired_plan(): void
    {
        $schedule = $this->save($this->invoice(), ['recurring_duration' => '1 day', 'cycles' => 5]);

        User::whereKey(self::COMPANY)->update(['plan_expire_date' => now()->subDay()]);
        $this->runDaily();
        User::whereKey(self::COMPANY)->update(['plan_expire_date' => now()->addYear()]);
        setSetting('recurring_sales_purchase_invoices', 'off', self::COMPANY);
        $this->runDaily();

        $this->assertSame([], $schedule->fresh()->duplicateIds());
    }

    public function test_people_without_the_permission_do_not_change_the_schedule(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, ['recurring_duration' => '1 month', 'cycles' => 3]);

        $this->actingAs(User::forceCreate(['name' => 'Recurring staff', 'email' => 'ri-' . uniqid() . '@example.test', 'password' => bcrypt('x'), 'type' => 'staff',
            'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'is_enable_login' => 1, 'email_verified_at' => now()])->fresh());
        $this->assertNotNull($this->save($invoice, []));
        $this->assertNotNull($this->save($invoice, ['recurring_duration' => 'no']));
        $this->assertSame(3, $this->save($invoice, ['recurring_duration' => '1 day', 'cycles' => 99])->cycles);
    }

    public function test_bad_values_do_not_crash(): void
    {
        $schedule = $this->save($this->invoice(), ['recurring_duration' => 'custom', 'count' => -5, 'day_type' => 'x', 'cycles' => 'abc']);
        $this->assertSame([1, 'month', 1], [(int) $schedule->count, $schedule->day_type, $schedule->cycles]);
        $this->assertNull($this->save($this->invoice(), ['recurring_duration' => 'hello']));
        $this->assertSame(365, (int) $this->save($this->invoice(), ['recurring_duration' => 'custom', 'count' => 999999, 'day_type' => 'day'])->count);
    }

    public function test_editing_the_invoice_does_not_create_the_same_months_again(): void
    {
        $invoice = $this->invoice(['invoice_date' => '2026-01-01']);
        $this->save($invoice, ['recurring_duration' => '1 month', 'cycles' => 3]);
        $this->runDaily();

        $same = $this->save($invoice, ['recurring_duration' => '1 month', 'cycles' => 5]);
        $this->assertSame([4, '2026-03-01'], [$same->pending_cycle, $same->modify_date->format('Y-m-d')]);

        $changed = $this->save($invoice, ['recurring_duration' => '1 week', 'cycles' => 5]);
        $this->assertTrue($changed->modify_date->gt(today()));

        $this->assertNull($this->save($invoice, ['recurring_duration' => 'no']));
    }

    public function test_the_form_gets_the_switch_and_the_saved_schedule(): void
    {
        $invoice = $this->invoice();
        $this->save($invoice, ['recurring_duration' => '1 month', 'unlimited_cycles' => true]);

        $this->actingAs($this->company)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($this->company->security_version ?? 1))])
            ->get(route('sales-invoices.edit', $invoice->id))
            ->assertInertia(fn ($page) => $page
                ->where('companyAllSetting.recurring_sales_purchase_invoices', 'on')
                ->where('invoice.recurring_data.unlimited_cycles', true)
                ->missing('invoice.recurring_data.created_by'));
    }
}
