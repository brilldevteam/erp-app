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
use Workdo\DoubleEntry\Services\CreditLimitControl;

/** Finance phase 2, D2a: credit limit warning and optional restrict when a sales invoice is posted. */
class CreditLimitControlTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
        DB::table('accounting_period_locks')->where('company_id', self::COMPANY)->update(['closed_from' => null, 'closed_through' => null]);
        $this->base = app(\Workdo\Account\Services\CurrencyConversionService::class)->baseCurrency(self::COMPANY);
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

    private function mode(string $check, string $restrict = 'off'): void
    {
        setSetting(CreditLimitControl::ENABLED, $check, self::COMPANY);
        setSetting(CreditLimitControl::RESTRICT, $restrict, self::COMPANY);
        Cache::forget('company_settings_'.self::COMPANY);
    }

    /** A new customer of company 4 with the given limit (null = not set). */
    private function customer(?float $limit): int
    {
        $user = DB::table('users')->insertGetId([
            'name' => 'D2A customer', 'email' => 'd2a-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'client', 'is_enable_login' => 0,
            'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('customers')->insert([
            'user_id' => $user, 'customer_code' => 'D2A'.substr(uniqid(), -6), 'company_name' => 'D2A customer', 'contact_person_name' => 'C', 'credit_limit' => $limit,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    /** A draft service invoice for the customer, with one untaxed line of the given amount. */
    private function draft(int $customer, float $amount): SalesInvoice
    {
        $this->post(route('sales-invoices.store'), [
            'customer_id' => $customer, 'type' => 'service', 'invoice_date' => now()->toDateString(), 'due_date' => now()->addWeek()->toDateString(),
            'currency_code' => $this->base, 'exchange_rate' => 1,
            'items' => [['product_id' => null, 'item_name' => 'Consulting', 'quantity' => 1, 'unit_price' => $amount, 'tax_percentage' => 0,
                'account_id' => DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('account_code', 'like', '4%')->value('id')]],
        ])->assertSessionHasNoErrors();

        return SalesInvoice::where('created_by', self::COMPANY)->where('customer_id', $customer)->latest('id')->firstOrFail();
    }

    private function postInvoice(SalesInvoice $invoice, array $data = []): array
    {
        session()->forget(['success', 'error']);
        $this->post(route('sales-invoices.post', $invoice), $data);

        return [session('success'), session('error'), $invoice->fresh()->status];
    }

    private function openInvoice(int $customer, float $balance, ?string $currency = null, ?float $rate = 1): void
    {
        DB::table('sales_invoices')->insert([
            'invoice_number' => 'D2A-'.uniqid(), 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31', 'customer_id' => $customer,
            'total_amount' => $balance, 'paid_amount' => 0, 'balance_amount' => $balance, 'status' => 'posted',
            'currency_code' => $currency, 'base_currency_code' => $this->base, 'exchange_rate' => $rate,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function history(SalesInvoice $invoice, string $action): ?object
    {
        return DB::table('invoice_status_histories')->where('document_type', 'sales_invoice')->where('document_id', $invoice->id)->where('action', $action)->first();
    }

    public function test_off_by_default_posts_without_any_check(): void
    {
        $customer = $this->customer(10);
        $invoice = $this->draft($customer, 500);
        [, $error, $status] = $this->postInvoice($invoice);
        $this->assertSame([null, 'posted'], [$error, $status]);
        $this->assertNull($this->history($invoice, 'credit_limit_warning'));
    }

    public function test_warn_mode_posts_and_keeps_the_excess_in_the_history(): void
    {
        $this->mode('on');
        $customer = $this->customer(100);
        $this->openInvoice($customer, 80);
        DB::table('credit_notes')->insert(['credit_note_number' => 'D2A-CN-'.uniqid(), 'credit_note_date' => '2026-12-05', 'customer_id' => $customer, 'reason' => 'QA',
            'status' => 'approved', 'total_amount' => 30, 'applied_amount' => 0, 'balance_amount' => 30, 'currency_code' => $this->base, 'base_currency_code' => $this->base,
            'exchange_rate' => 1, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);

        // 80 open - 30 unapplied credit = 50; + 40 = 90, within 100: no warning.
        $within = $this->draft($customer, 40);
        $this->assertFalse(app(CreditLimitControl::class)->check($within)['over']);
        [, $error, $status] = $this->postInvoice($within);
        $this->assertSame([null, 'posted'], [$error, $status]);
        $this->assertNull($this->history($within, 'credit_limit_warning'));

        // Now 90 + 60 = 150 > 100: posts with a warning.
        $over = $this->draft($customer, 60);
        [$success, $error, $status] = $this->postInvoice($over);
        $this->assertSame([null, 'posted'], [$error, $status]);
        $this->assertStringContainsString('exceeded by 50.00', (string) $success);
        $meta = json_decode($this->history($over, 'credit_limit_warning')->metadata, true);
        $this->assertSame([100.0, 90.0, 60.0, 150.0, 50.0], [(float) $meta['limit'], (float) $meta['current'], (float) $meta['invoice'], (float) $meta['after'], (float) $meta['excess']]);
    }

    public function test_restrict_mode_needs_permission_and_reason_and_posts_once(): void
    {
        $this->mode('on', 'on');
        $customer = $this->customer(100);
        $invoice = $this->draft($customer, 150);
        $journals = fn () => JournalEntry::whereIn('reference_type', ['sales_invoice', 'service_invoice'])->where('reference_id', $invoice->id)->count();

        [, $error, $status] = $this->postInvoice($invoice);
        $this->assertStringContainsString('Give a reason to post over the credit limit', (string) $error);
        $this->assertSame(['draft', 0], [$status, $journals()]);

        // Staff who may post but not override: refused even with a reason.
        $id = DB::table('users')->insertGetId(['name' => 'D2A Staff', 'email' => 'd2as-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['post-sales-invoices', 'manage-sales-invoices', 'manage-any-sales-invoices']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        [, $error, $status] = $this->postInvoice($invoice, ['credit_limit_override_reason' => 'Urgent']);
        $this->assertNotNull($error);
        $this->assertSame('draft', $status);

        // The company may override, only with a reason.
        $this->login(User::findOrFail(self::COMPANY));
        [, $error, $status] = $this->postInvoice($invoice, ['credit_limit_override_reason' => '  ']);
        $this->assertStringContainsString('Give a reason', (string) $error);
        $this->assertSame('draft', $status);
        [, $error, $status] = $this->postInvoice($invoice, ['credit_limit_override_reason' => 'Director approved']);
        $this->assertSame([null, 'posted', 1], [$error, $status, $journals()]);
        $this->assertSame('Director approved', $this->history($invoice, 'credit_limit_override')->reason);

        // A double click posts nothing more.
        [, $error] = $this->postInvoice($invoice, ['credit_limit_override_reason' => 'Director approved']);
        $this->assertNotNull($error);
        $this->assertSame(1, $journals());
    }

    public function test_blank_limit_means_no_limit_and_zero_means_no_credit(): void
    {
        $this->mode('on', 'on');
        $none = $this->draft($this->customer(null), 999);
        $this->assertNull(app(CreditLimitControl::class)->check($none));
        $this->assertSame('posted', $this->postInvoice($none)[2]);

        $zero = $this->draft($this->customer(0), 10);
        [, $error, $status] = $this->postInvoice($zero);
        $this->assertStringContainsString('exceeded by 10.00', (string) $error);
        $this->assertSame('draft', $status);
    }

    public function test_unknown_exposure_warns_and_is_never_treated_as_within(): void
    {
        $this->mode('on', 'on');
        $customer = $this->customer(1000);
        $this->openInvoice($customer, 50, 'USD', 1); // foreign at rate 1: not confirmed
        $invoice = $this->draft($customer, 10);
        $check = app(CreditLimitControl::class)->check($invoice);
        $this->assertSame([true, null, false], [$check['unknown'], $check['after'], $check['over']]);
        [, $error, $status] = $this->postInvoice($invoice);
        $this->assertStringContainsString('Unknown', (string) $error);
        $this->assertSame('draft', $status);

        $this->mode('on');
        [$success, $error, $status] = $this->postInvoice($invoice);
        $this->assertSame([null, 'posted'], [$error, $status]);
        $this->assertStringContainsString('Unknown', (string) $success);
        $this->assertTrue(json_decode($this->history($invoice, 'credit_limit_warning')->metadata, true)['unknown']);
    }

    public function test_settings_need_the_permission_and_are_audited(): void
    {
        $this->put(route('double-entry.credit-limits.control'), ['check' => true, 'restrict' => true])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertSame([true, true], [CreditLimitControl::enabled(self::COMPANY), CreditLimitControl::restrict(self::COMPANY)]);
        $this->put(route('double-entry.credit-limits.control'), ['check' => false, 'restrict' => true])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertSame([false, false], [CreditLimitControl::enabled(self::COMPANY), CreditLimitControl::restrict(self::COMPANY)]);
        $this->assertGreaterThan(0, DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_number', 'Credit limit check')->count());

        $id = DB::table('users')->insertGetId(['name' => 'D2A NoPerm', 'email' => 'd2an-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->login(User::findOrFail($id));
        $this->put(route('double-entry.credit-limits.control'), ['check' => true, 'restrict' => false])->assertForbidden();
    }
}
