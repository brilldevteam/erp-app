<?php

namespace Tests\Smoke;

use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\JournalEntry;
use Workdo\DoubleEntry\Models\InvoiceWriteOff;
use Workdo\DoubleEntry\Services\InvoiceWriteOffs;

/** Finance phase 2, D2b: bad-debt write-off as a sales invoice action. */
class InvoiceWriteOffTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private string $base;
    private int $badDebt;
    private int $receivable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
        $this->badDebt = (int) DB::table('chart_of_accounts')->where('chart_of_accounts.created_by', self::COMPANY)
            ->join('account_types', 'account_types.id', '=', 'chart_of_accounts.account_type_id')
            ->join('account_categories', 'account_categories.id', '=', 'account_types.category_id')
            ->where('account_categories.type', 'expenses')->orderBy('chart_of_accounts.account_code')->value('chart_of_accounts.id');
        $this->receivable = (int) DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '1100')->value('id');
    }

    protected function tearDown(): void
    {
        Cache::forget('company_settings_'.self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY.'_public');
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(): void
    {
        setSetting(InvoiceWriteOffs::ENABLED, 'on', self::COMPANY);
        setSetting(InvoiceWriteOffs::ACCOUNT, (string) $this->badDebt, self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    private function customer(): int
    {
        $user = DB::table('users')->insertGetId([
            'name' => 'D2B customer', 'email' => 'd2b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'client', 'is_enable_login' => 0,
            'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customers')->insert([
            'user_id' => $user, 'customer_code' => 'D2B'.substr(uniqid(), -6), 'company_name' => 'D2B customer', 'contact_person_name' => 'C',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    /** A posted service invoice of the given amount, in company currency or the given one. */
    private function postedInvoice(float $amount, ?string $currency = null, float $rate = 1): SalesInvoice
    {
        $customer = $this->customer();
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $customer, 'type' => 'service', 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $currency ?? $this->base, 'exchange_rate' => $rate,
            'items' => [['product_id' => null, 'item_name' => 'Consulting', 'quantity' => 1, 'unit_price' => $amount, 'tax_percentage' => 0,
                'account_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', 'like', '4%')->value('id')]],
        ])->assertSessionHasNoErrors();
        $invoice = SalesInvoice::where('created_by', self::COMPANY)->where('customer_id', $customer)->latest('id')->firstOrFail();
        session()->forget(['success', 'error']);
        $this->post(route('sales-invoices.post', $invoice));
        $this->assertNull(session('error'), (string) session('error'));

        return $invoice->fresh();
    }

    private function writeOff(SalesInvoice $invoice, float $amount, array $extra = [])
    {
        session()->forget(['success', 'error', 'errors']);

        return $this->post(route('double-entry.write-offs.store', $invoice), $extra + ['amount' => $amount, 'write_off_date' => now()->toDateString(), 'reason' => 'Customer insolvent']);
    }

    /** [account_id => [debit, credit, contact]] of a journal. */
    private function lines(int $journalId): array
    {
        return DB::table('journal_entry_items')->where('journal_entry_id', $journalId)->get()
            ->mapWithKeys(fn ($l) => [$l->account_id => [(float) $l->debit_amount, (float) $l->credit_amount, $l->contact_id ? (int) $l->contact_id : null]])->all();
    }

    public function test_off_by_default_writes_nothing(): void
    {
        $invoice = $this->postedInvoice(100);
        $this->writeOff($invoice, 30)->assertSessionHasErrors('amount');
        $this->assertSame(0, InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->count());
        $this->assertEquals(100.0, (float) $invoice->fresh()->balance_amount);
    }

    public function test_partial_then_full_write_off_posts_journals_and_reduces_balance_once(): void
    {
        $this->switchOn();
        $invoice = $this->postedInvoice(100);

        $this->writeOff($invoice, 30, ['request_token' => 'tok-1'])->assertSessionHasNoErrors();
        $this->writeOff($invoice, 30, ['request_token' => 'tok-1'])->assertSessionHasNoErrors();
        $this->assertSame(1, InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->count(), 'a double click writes off once');
        $fresh = $invoice->fresh();
        $this->assertSame([70.0, 30.0, 'partial'], [(float) $fresh->balance_amount, (float) $fresh->written_off_amount, $fresh->status]);
        $row = InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->first();
        $this->assertEquals([$this->badDebt => [30.0, 0.0, null], $this->receivable => [0.0, 30.0, (int) $invoice->customer_id]], $this->lines($row->journal_id));
        $this->assertSame('invoice_write_off', JournalEntry::find($row->journal_id)->reference_type);
        $this->assertTrue(DB::table('invoice_status_histories')->where('document_id', $invoice->id)->where('action', 'written_off')->exists());

        $this->writeOff($invoice, 70.01)->assertSessionHasErrors('amount');
        $this->writeOff($invoice, 70)->assertSessionHasNoErrors();
        $fresh = $invoice->fresh();
        $this->assertSame([0.0, 100.0, 'paid'], [(float) $fresh->balance_amount, (float) $fresh->written_off_amount, $fresh->status]);
        $this->writeOff($invoice, 1)->assertSessionHasErrors('amount');
    }

    public function test_revert_and_cancel_refused_until_write_off_is_cancelled_with_a_compensating_journal(): void
    {
        $this->switchOn();
        $invoice = $this->postedInvoice(100);
        $this->writeOff($invoice, 40)->assertSessionHasNoErrors();

        $this->assertThrows(fn () => app(\App\Services\InvoiceReversionService::class)->sales($invoice->fresh(), 'QA'), \RuntimeException::class);
        $this->assertThrows(fn () => app(\App\Services\InvoiceCancellationService::class)->sales($invoice->fresh(), 'QA'), \RuntimeException::class);

        $row = InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->first();
        $this->post(route('double-entry.write-offs.cancel', $row), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('double-entry.write-offs.cancel', $row), ['reason' => 'Customer paid after all'])->assertSessionHasNoErrors();
        $row->refresh();
        $fresh = $invoice->fresh();
        $this->assertSame(['cancelled', 100.0, 0.0, 'posted'], [$row->status, (float) $fresh->balance_amount, (float) $fresh->written_off_amount, $fresh->status]);
        $cancel = JournalEntry::find($row->cancel_journal_id);
        $this->assertSame([(int) $row->journal_id, 'invoice_write_off_cancel'], [(int) $cancel->reversal_of_id, $cancel->reference_type]);
        $this->assertEquals([$this->badDebt => [0.0, 40.0, null], $this->receivable => [40.0, 0.0, (int) $invoice->customer_id]], $this->lines($cancel->id));
        $this->assertSame('posted', JournalEntry::find($row->journal_id)->status, 'the original journal is not touched');
        $this->post(route('double-entry.write-offs.cancel', $row), ['reason' => 'again'])->assertSessionHasErrors('reason');
    }

    public function test_payment_after_partial_write_off_keeps_the_write_off_out_of_the_balance(): void
    {
        $this->switchOn();
        $invoice = $this->postedInvoice(100);
        $this->writeOff($invoice, 30)->assertSessionHasNoErrors();
        $this->post(route('account.customer-payments.store'), [
            'payment_date' => now()->toDateString(), 'customer_id' => $invoice->customer_id, 'payment_mode' => 'cash',
            'bank_account_id' => DB::table('bank_accounts')->where('created_by', self::COMPANY)->where('is_active', true)->whereNotNull('gl_account_id')->value('id'),
            'payment_amount' => 70, 'currency_code' => $this->base, 'exchange_rate' => 1,
            'allocations' => [['invoice_id' => $invoice->id, 'amount' => 70]],
        ])->assertSessionHasNoErrors();
        $payment = \Workdo\Account\Models\CustomerPayment::where('created_by', self::COMPANY)->latest('id')->firstOrFail();
        $this->patch(route('account.customer-payments.update-status', $payment), ['status' => 'cleared']);
        $fresh = $invoice->fresh();
        $this->assertSame([0.0, 70.0, 30.0, 'paid'], [(float) $fresh->balance_amount, (float) $fresh->paid_amount, (float) $fresh->written_off_amount, $fresh->status]);
    }

    public function test_foreign_invoice_posts_at_its_rate_and_closed_month_is_refused(): void
    {
        $this->switchOn();
        $invoice = $this->postedInvoice(50, 'USD', 3.64);
        $this->writeOff($invoice, 10)->assertSessionHasNoErrors();
        $row = InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->first();
        $this->assertSame([10.0, 36.4], [(float) $row->amount, (float) $row->base_amount]);
        $this->assertEquals([$this->badDebt => [36.4, 0.0, null], $this->receivable => [0.0, 36.4, (int) $invoice->customer_id]], $this->lines($row->journal_id));

        $this->writeOff($invoice, 1, ['write_off_date' => now()->subYears(3)->toDateString()])->assertSessionHasErrors('write_off_date');
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => '2000-01-01', 'closed_through' => now()->endOfMonth()->toDateString()]);
        session()->forget(['success', 'error']);
        $this->post(route('double-entry.write-offs.store', $invoice), ['amount' => 1, 'write_off_date' => now()->toDateString(), 'reason' => 'QA']);
        $this->assertNotNull(session('error'));
        $this->assertSame(1, InvoiceWriteOff::where('sales_invoice_id', $invoice->id)->count());
    }

    public function test_permissions_isolation_and_settings(): void
    {
        $this->switchOn();
        $invoice = $this->postedInvoice(100);

        // Another company cannot write off this invoice.
        $other = User::where('type', 'company')->where('id', '!=', self::COMPANY)->orderBy('id')->firstOrFail();
        $this->login($other);
        $this->writeOff($invoice, 10)->assertNotFound();
        $this->login(User::findOrFail(self::COMPANY));

        // Without the permission: refused.
        $role = DB::table('roles')->where('name', 'company')->value('id');
        $perm = DB::table('permissions')->where('name', InvoiceWriteOffs::PERMISSION)->value('id');
        DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $perm)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->writeOff($invoice, 10)->assertForbidden();
        DB::table('role_has_permissions')->insert(['role_id' => $role, 'permission_id' => $perm]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        // Settings: only an expense account, and the change is audited.
        $asset = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', '1100')->value('id');
        $this->put(route('double-entry.write-offs.settings'), ['enabled' => true, 'account_id' => $asset])->assertSessionHasErrors('account_id');
        $this->put(route('double-entry.write-offs.settings'), ['enabled' => false, 'account_id' => $this->badDebt])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertFalse(InvoiceWriteOffs::enabled(self::COMPANY));
        $this->assertTrue(DB::table('audit_logs')->where('company_id', self::COMPANY)->where('new_values', 'like', '%'.InvoiceWriteOffs::ENABLED.'%')->exists());
        $this->writeOff($invoice, 10)->assertSessionHasErrors('amount');
    }
}
