<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Services\CreditLimitPreview;

/**
 * Shakir Step 5 stage S8 (PROVISIONAL): customer credit limits and the read-only over-limit preview. Checks:
 * off by default; null vs 0 limits; exposure = open invoices (including partly paid) - credit notes not applied
 * - payments not allocated, at each document's saved rate, with rounding; drafts, cancelled and other
 * companies' documents ignored; a foreign document with an unconfirmed rate makes the exposure Unknown;
 * screen/print/Excel parity; limit changes need the dedicated permission and the switch, are validated and
 * audited; company isolation; nothing warns, blocks, changes an invoice or posts a journal; vendors untouched.
 */
class CreditLimitPreviewTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;

    protected function setUp(): void
    {
        parent::setUp();
        $this->login(User::findOrFail(self::COMPANY));
    }

    protected function tearDown(): void
    {
        foreach ([self::COMPANY, self::OTHER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function switchOn(int $company = self::COMPANY): void
    {
        setSetting(CreditLimitPreview::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Credit Staff', 'email' => 'cl-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        $user->givePermissionTo($permissions);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function customer(string $code, ?float $limit, int $company = self::COMPANY, ?int $creator = null): array
    {
        $user = DB::table('users')->insertGetId([
            'name' => 'CL '.$code, 'email' => 'clc-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'client', 'is_enable_login' => 0,
            'lang' => 'en', 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('customers')->insertGetId([
            'user_id' => $user, 'customer_code' => $code, 'company_name' => 'Customer '.$code, 'contact_person_name' => 'C', 'credit_limit' => $limit,
            'creator_id' => $creator ?? $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'user' => $user];
    }

    private function invoice(array $c, string $number, float $balance, string $status = 'posted', ?string $currency = null, ?float $rate = 1, int $company = self::COMPANY): int
    {
        return DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $number, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31', 'customer_id' => $c['user'],
            'total_amount' => $balance, 'paid_amount' => 0, 'balance_amount' => $balance, 'status' => $status,
            'currency_code' => $currency, 'base_currency_code' => 'QAR', 'exchange_rate' => $rate,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function creditNote(array $c, string $number, float $balance, string $status = 'approved'): void
    {
        DB::table('credit_notes')->insert([
            'credit_note_number' => $number, 'credit_note_date' => '2026-12-05', 'customer_id' => $c['user'], 'reason' => 'QA', 'status' => $status,
            'total_amount' => $balance, 'applied_amount' => 0, 'balance_amount' => $balance, 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function payment(array $c, string $number, float $amount, float $allocated, ?int $invoice, string $status = 'cleared', bool $imported = false): void
    {
        $id = DB::table('customer_payments')->insertGetId([
            'payment_number' => $number, 'payment_date' => '2026-12-06', 'customer_id' => $c['user'], 'bank_account_id' => 25, 'payment_amount' => $amount, 'status' => $status,
            'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1, 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($allocated > 0) {
            DB::table('customer_payment_allocations')->insert(['payment_id' => $id, 'invoice_id' => $invoice, 'allocated_amount' => $allocated, 'exchange_difference' => 0,
                'creator_id' => $imported ? null : self::COMPANY, 'created_by' => $imported ? null : self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $c = [
            'a' => $this->customer('CLA', 1000), 'b' => $this->customer('CLB', null), 'c' => $this->customer('CLC', 0),
            'd' => $this->customer('CLD', 5000), 'e' => $this->customer('CLE', 100), 'f' => $this->customer('CLF', 500),
        ];
        // A: 1,600 + partly paid 250 - credit note 200 - unallocated payment 300 (400 less 100 allocated) = 1,350; over by 350.
        $inv = $this->invoice($c['a'], 'CL-INV-A1', 1600);
        DB::table('sales_invoices')->insert(['invoice_number' => 'CL-INV-A2', 'invoice_date' => '2026-12-02', 'due_date' => '2026-12-31', 'customer_id' => $c['a']['user'],
            'total_amount' => 500, 'paid_amount' => 250, 'balance_amount' => 250, 'status' => 'partial', 'currency_code' => 'QAR', 'base_currency_code' => 'QAR', 'exchange_rate' => 1,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->creditNote($c['a'], 'CL-CN-A', 200);
        $this->payment($c['a'], 'CL-PAY-A', 400, 100, $inv);
        // Ignored: draft invoice, draft credit note, cancelled payment, fully paid invoice.
        $this->invoice($c['a'], 'CL-INV-DRAFT', 9999, 'draft');
        $this->creditNote($c['a'], 'CL-CN-DRAFT', 5000, 'draft');
        $this->payment($c['a'], 'CL-PAY-CANCEL', 7777, 0, null, 'cancelled');
        // Fully allocated payment from the Zoho import: its allocation has no created_by and must still count.
        $this->payment($c['a'], 'CL-PAY-IMPORTED', 500, 500, $inv, 'cleared', true);
        $this->invoice($c['a'], 'CL-INV-PAID', 0, 'paid');
        $this->invoice($c['b'], 'CL-INV-B', 500);
        $this->invoice($c['c'], 'CL-INV-C', 10);
        $this->invoice($c['d'], 'CL-INV-D-USD', 100, 'posted', 'USD', 3.64);
        $this->invoice($c['d'], 'CL-INV-D-EUR', 50, 'posted', 'EUR', 1);
        // E: 33.33 x 3.6411 = 121.357863 -> 121.36; over by 21.36.
        $this->invoice($c['e'], 'CL-INV-E', 33.33, 'overdue', 'USD', 3.6411);

        return $c;
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'credit-limit-preview']))->assertOk()->json();
    }

    private function customerRow(array $data, string $code): array
    {
        return collect($data['rows'])->first(fn ($r) => str_ends_with((string) ($r['customer'] ?? ''), '('.$code.')')) ?? [];
    }

    private function docRow(array $data, string $number): array
    {
        return collect($data['rows'])->first(fn ($r) => str_contains((string) ($r['document'] ?? ''), $number.' (')) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_and_existing_customers_have_no_limit(): void
    {
        $this->assertFalse(CreditLimitPreview::enabled(self::COMPANY));
        $this->assertSame(0, DB::table('customers')->whereNotNull('credit_limit')->count(), 'no limit is filled in by the migration');
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
        $this->get(route('double-entry.credit-limits.index'))->assertOk();
    }

    public function test_exposure_limits_and_unknown_values(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('sales_invoices')->max('updated_at')];
        $this->setUpCase();
        $invoices = DB::table('sales_invoices')->where('invoice_number', 'like', 'CL-INV-%')->orderBy('id')->get()->toArray();
        $data = $this->report();

        $a = $this->customerRow($data, 'CLA');
        $this->assertEquals([1350, 1000, -350], [$a['exposure'], $a['limit'], $a['headroom']]);
        $this->assertStringContainsString('Over the limit by 350.00', $a['status']);
        $this->assertEquals(1600, $this->docRow($data, 'CL-INV-A1')['exposure']);
        $this->assertEquals(250, $this->docRow($data, 'CL-INV-A2')['exposure'], 'a partly paid invoice counts its balance');
        $this->assertEquals(-200, $this->docRow($data, 'CL-CN-A')['exposure']);
        $this->assertEquals(-300, $this->docRow($data, 'CL-PAY-A')['exposure'], 'only the unallocated part of a payment');
        foreach (['CL-INV-DRAFT', 'CL-CN-DRAFT', 'CL-PAY-CANCEL', 'CL-INV-PAID'] as $ignored) {
            $this->assertSame([], $this->docRow($data, $ignored), $ignored.' is not counted');
        }

        $b = $this->customerRow($data, 'CLB');
        $this->assertEquals(500, $b['exposure']);
        $this->assertNull($b['limit'], 'no limit is blank, not 0');
        $this->assertNull($b['headroom']);
        $this->assertSame('No limit set', $b['status']);

        $c = $this->customerRow($data, 'CLC');
        $this->assertEquals([10, 0, -10], [$c['exposure'], $c['limit'], $c['headroom']]);
        $this->assertStringContainsString('Limit is 0', $c['status']);

        $d = $this->customerRow($data, 'CLD');
        $this->assertNull($d['exposure'], 'an unconfirmed rate makes the exposure Unknown, not 0');
        $this->assertSame('Known part: 364.00', $d['document']);
        $this->assertStringContainsString('Unknown', $d['status']);
        $this->assertEquals(364.00, $this->docRow($data, 'CL-INV-D-USD')['exposure']);
        $this->assertSame('3.64', $this->docRow($data, 'CL-INV-D-USD')['rate']);
        $this->assertNull($this->docRow($data, 'CL-INV-D-EUR')['exposure']);
        $this->assertSame('Rate not confirmed for EUR', $this->docRow($data, 'CL-INV-D-EUR')['status']);

        $e = $this->customerRow($data, 'CLE');
        $this->assertEquals([121.36, -21.36], [$e['exposure'], $e['headroom']]);

        $f = $this->customerRow($data, 'CLF');
        $this->assertEquals([0, 500, 500], [$f['exposure'], $f['limit'], $f['headroom']]);
        $this->assertSame('subtotal', $f['_style']);

        // Groups: over first, then unknown, then within.
        $order = collect($data['rows'])->pluck('customer')->filter()->values()->all();
        $this->assertTrue(array_search('Over the limit', $order) < array_search('Customer CLA (CLA)', $order));
        $this->assertTrue(array_search('Customer CLA (CLA)', $order) < array_search('Unknown: no limit set or exposure uncertain', $order));
        $this->assertTrue(array_search('Customer CLD (CLD)', $order) < array_search('Within the limit', $order));
        $this->assertTrue(array_search('Within the limit', $order) < array_search('Customer CLF (CLF)', $order));

        $this->assertGreaterThanOrEqual(3, $this->summary($data, 'Customers over the limit'));
        $this->assertGreaterThanOrEqual(1, $this->summary($data, 'Customers with Unknown exposure'));
        $this->assertNotNull($this->summary($data, 'Total exposure (known values only)'));
        $this->assertSame($before[0], DB::table('journal_entries')->count(), 'no journal posted');
        $this->assertEquals($invoices, DB::table('sales_invoices')->where('invoice_number', 'like', 'CL-INV-%')->orderBy('id')->get()->toArray(), 'invoices unchanged');
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->setUpCase();
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'credit-limit-preview']))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->pluck('exposure')->all() == collect($data['rows'])->pluck('exposure')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'credit-limit-preview']))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $a = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Customer CLA (CLA)');
        $this->assertEquals([1350, 1000, -350], [$num($a[5]), $num($a[6]), $num($a[7])]);
        $b = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Customer CLB (CLB)');
        $this->assertSame('', trim((string) $b[6]), 'no limit is blank, not 0');
        $c = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Customer CLC (CLC)');
        $this->assertEquals(0, $num($c[6]), 'a limit of 0 is written as 0');
        $this->assertNotSame('', trim((string) $c[6]));
        $d = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Customer CLD (CLD)');
        $this->assertSame('', trim((string) $d[5]), 'Unknown exposure is blank, not 0');
        $this->assertSame('Known part: 364.00', $d[1]);
    }

    public function test_limit_changes_need_the_permission_and_switch_and_are_audited(): void
    {
        $c = $this->customer('CLEDIT', null);
        $vendors = DB::table('vendors')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray();
        $url = route('double-entry.credit-limits.update', $c['id']);

        $this->put($url, ['credit_limit' => 100])->assertForbidden();
        $this->assertNull(DB::table('customers')->where('id', $c['id'])->value('credit_limit'), 'switch off: no change');

        $this->switchOn();
        $this->put($url, ['credit_limit' => -1])->assertSessionHasErrors('credit_limit');
        $this->put($url, ['credit_limit' => 'abc'])->assertSessionHasErrors('credit_limit');
        $this->put($url, ['credit_limit' => '12.345'])->assertSessionHasErrors('credit_limit');
        $this->put($url, ['credit_limit' => '2500.50'])->assertSessionHasNoErrors();
        $this->assertEquals(2500.50, DB::table('customers')->where('id', $c['id'])->value('credit_limit'));
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_type', 'customer')->where('document_id', $c['id'])->orderByDesc('id')->first();
        $this->assertSame(['credit_limit' => null], json_decode($audit->old_values, true));
        $this->assertEquals(2500.50, json_decode($audit->new_values, true)['credit_limit']);

        $this->put($url, ['credit_limit' => 0])->assertSessionHasNoErrors();
        $this->assertSame('0.00', DB::table('customers')->where('id', $c['id'])->value('credit_limit'), '0 is kept as a limit of zero');
        $this->put($url, ['credit_limit' => null])->assertSessionHasNoErrors();
        $this->assertNull(DB::table('customers')->where('id', $c['id'])->value('credit_limit'), 'empty clears it');
        $this->assertSame(3, DB::table('audit_logs')->where('document_type', 'customer')->where('document_id', $c['id'])->count());

        // Without the edit right, or seeing only own customers, no change.
        $viewer = $this->staff(['manage-credit-limit-preview', 'manage-customers', 'manage-any-customers']);
        $this->login($viewer);
        $this->put($url, ['credit_limit' => 1])->assertForbidden();
        $this->get(route('double-entry.credit-limits.index'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('canEdit', false));
        $own = $this->staff(['manage-credit-limit-preview', 'edit-customer-credit-limits', 'manage-customers']);
        $this->login($own);
        $this->put($url, ['credit_limit' => 1])->assertForbidden();
        $mine = $this->customer('CLMINE', null, self::COMPANY, $own->id);
        $this->put(route('double-entry.credit-limits.update', $mine['id']), ['credit_limit' => 7])->assertSessionHasNoErrors();
        $this->assertEquals(7, DB::table('customers')->where('id', $mine['id'])->value('credit_limit'));
        $this->assertNull(DB::table('customers')->where('id', $c['id'])->value('credit_limit'));

        // Another company cannot change it.
        $this->login(User::findOrFail(self::OTHER));
        $this->switchOn(self::OTHER);
        $this->put($url, ['credit_limit' => 1])->assertNotFound();

        $this->assertEquals($vendors, DB::table('vendors')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray(), 'vendors untouched');
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->setUpCase();
        $other = $this->customer('CLOTHER', 1, self::OTHER);
        $this->invoice($other, 'CL-INV-OTHER', 999, 'posted', null, 1, self::OTHER);
        $text = json_encode($this->report());
        $this->assertStringNotContainsString('CLOTHER', $text);

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $text = json_encode($this->report());
        $this->assertStringNotContainsString('CLA)', $text);
        $this->assertStringContainsString('CLOTHER', $text);

        $this->login($this->staff(['manage-double-entry-reports', 'manage-customers', 'manage-any-customers']));
        $this->get(route('double-entry.credit-limits.index'))->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('Customers are not shown', $data['notes'][0]);
        $excel = $this->get(route('double-entry.reports.finance.excel', ['report' => 'credit-limit-preview']))->assertOk();
        $this->assertStringNotContainsString('CLA', json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false)));

        $this->login($this->staff(['manage-double-entry-reports', 'manage-credit-limit-preview']));
        $this->assertSame([], $this->report()['rows'], 'no customer right: no rows');

        $own = $this->staff(['manage-double-entry-reports', 'manage-credit-limit-preview', 'manage-customers']);
        $mine = $this->customer('CLOWN', 50, self::COMPANY, $own->id);
        $this->invoice($mine, 'CL-INV-OWN', 60);
        $this->login($own);
        $names = collect($this->report()['rows'])->pluck('customer')->filter()->implode(' ');
        $this->assertStringContainsString('(CLOWN)', $names);
        $this->assertStringNotContainsString('(CLA)', $names);
    }

    public function test_switch_is_audited(): void
    {
        $this->put(route('double-entry.credit-limits.switch'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->assertTrue(CreditLimitPreview::enabled(self::COMPANY));
        $this->assertSame('Credit limit preview', DB::table('audit_logs')->where('company_id', self::COMPANY)->orderByDesc('id')->value('document_number'));
    }
}
