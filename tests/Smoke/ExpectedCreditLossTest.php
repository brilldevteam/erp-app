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
use Workdo\DoubleEntry\Services\ExpectedCreditLoss;

/**
 * Shakir Step 5 stage S4 (PROVISIONAL): expected credit loss provision preview. Checks: off by default;
 * buckets, partial payments and cent rounding; a bucket without a rate is Unknown (not 0) and totals say
 * "known values only"; 0% is a real rate; rate validation; screen/print/Excel parity; company isolation;
 * permissions; audit; nothing posted or changed.
 *
 * As of 2031-06-30 every real Brill invoice is over 90 days overdue, so the other buckets hold only the
 * fixtures below.
 */
class ExpectedCreditLossTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const CUSTOMER = 665;
    private const DATE = '2031-06-30';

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
        setSetting(ExpectedCreditLoss::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function invoice(float $total, float $balance, string $due, string $date = '2031-01-01'): array
    {
        $number = 'QA-ECL-'.uniqid();
        $id = DB::table('sales_invoices')->insertGetId([
            'invoice_number' => $number, 'invoice_date' => $date, 'due_date' => $due, 'customer_id' => self::CUSTOMER,
            'subtotal' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'total_amount' => $total, 'paid_amount' => $total - $balance, 'balance_amount' => $balance,
            'status' => $balance < $total ? 'partial' : 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'number' => $number];
    }

    private function rates(array $rates)
    {
        return $this->put(route('double-entry.ecl.rates'), ['rates' => $rates]);
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $this->rates(['current' => 1, '1_30_days' => 2.5, '31_60_days' => 10, '61_90_days' => 25, 'over_90_days' => ''])->assertSessionHasNoErrors();

        return [
            'current' => $this->invoice(1000, 1000, '2031-07-10'),          // not due: 1% = 10.00
            'thirty' => $this->invoice(500, 333.33, '2031-06-15'),          // 15 days, part paid: 2.5% of 333.33 = 8.333 -> 8.33
            'sixty' => $this->invoice(333.33, 333.33, '2031-05-10'),        // 51 days: 10% = 33.333 -> 33.33
            'ninety' => $this->invoice(200, 200, '2031-04-15'),             // 76 days: 25% = 50.00
            'old' => $this->invoice(100, 100, '2031-01-01'),                // 180 days: no rate -> Unknown
            'later' => $this->invoice(70, 70, '2031-08-01', '2031-07-05'),  // dated after the as-of date: left out
        ];
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'ecl-provision-preview', 'as_of_date' => self::DATE]))->assertOk()->json();
    }

    private function row(array $data, string $label): array
    {
        return collect($data['rows'])->first(fn ($r) => ($r['label'] ?? null) === $label) ?? [];
    }

    private function bucket(array $data, string $startsWith): array
    {
        return collect($data['rows'])->first(fn ($r) => str_starts_with($r['label'] ?? '', $startsWith)) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_nothing_can_change_and_the_preview_is_empty(): void
    {
        $this->assertFalse(ExpectedCreditLoss::enabled(self::COMPANY));
        $this->get(route('double-entry.ecl.index'))->assertOk();
        $this->rates(['current' => 1])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_buckets_rounding_partial_payments_and_unknown_without_a_rate(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('sales_invoices')->where('created_by', self::COMPANY)->sum('balance_amount')];
        $case = $this->setUpCase();
        $before[1] += 1000 + 333.33 + 333.33 + 200 + 100 + 70;
        $data = $this->report();

        $this->assertEquals([1000, 10.0], [$this->row($data, $case['current']['number'])['balance'], $this->row($data, $case['current']['number'])['provision']]);
        $this->assertEquals([333.33, 8.33, 15], [$this->row($data, $case['thirty']['number'])['balance'], $this->row($data, $case['thirty']['number'])['provision'], $this->row($data, $case['thirty']['number'])['days']]);
        $this->assertEquals(33.33, $this->row($data, $case['sixty']['number'])['provision']);
        $this->assertEquals(50, $this->row($data, $case['ninety']['number'])['provision']);
        $old = $this->row($data, $case['old']['number']);
        $this->assertNull($old['provision'], 'no rate: Unknown, not 0');
        $this->assertStringContainsString('Unknown', $old['status']);
        $this->assertSame([], $this->row($data, $case['later']['number']), 'dated after the as-of date');
        $this->assertNotEmpty($this->row($data, $case['current']['number'])['_link']['label'] ?? null, 'links to the invoice');

        // Matrix: the first four buckets hold only the fixtures.
        $this->assertEquals([1000, '1%', 10], [$this->bucket($data, 'Not yet due')['balance'], $this->bucket($data, 'Not yet due')['rate'], $this->bucket($data, 'Not yet due')['provision']]);
        $this->assertEquals([333.33, '2.5%', 8.33], [$this->bucket($data, '1-30 days')['balance'], $this->bucket($data, '1-30 days')['rate'], $this->bucket($data, '1-30 days')['provision']]);
        $over = $this->bucket($data, 'Over 90 days');
        $this->assertSame('Not set', $over['rate']);
        $this->assertNull($over['provision']);
        $this->assertGreaterThanOrEqual(100, $over['balance']);
        $total = $this->row($data, 'Total (known values only)');
        $this->assertEquals(101.66, $total['provision']);
        $this->assertEquals(101.66, $this->summary($data, 'Expected credit loss (known values only)'));
        $this->assertEquals($over['balance'], $this->summary($data, 'Open balance without a loss rate'));
        $this->assertEquals(1, $this->summary($data, 'Buckets without a loss rate'));
        $this->assertEquals(round(1866.66 + $over['balance'], 2), round($this->summary($data, 'Open receivables'), 2));

        // 0% is a real rate: the bucket is known and the totals are complete.
        $this->rates(['current' => 1, '1_30_days' => 2.5, '31_60_days' => 10, '61_90_days' => 25, 'over_90_days' => 0])->assertSessionHasNoErrors();
        $data = $this->report();
        $this->assertEquals(0, $this->row($data, $case['old']['number'])['provision']);
        $this->assertEquals(101.66, $this->summary($data, 'Expected credit loss'));
        $this->assertEquals(0, $this->summary($data, 'Buckets without a loss rate'));
        $this->assertNotEmpty($this->row($data, 'Total'));

        $this->assertEquals($before, [DB::table('journal_entries')->count(), round((float) DB::table('sales_invoices')->where('created_by', self::COMPANY)->sum('balance_amount'), 2)], 'nothing posted or changed');
    }

    public function test_rates_are_validated_and_empty_stays_not_set(): void
    {
        $this->switchOn();
        $this->rates(['current' => 101])->assertSessionHasErrors('rates.current');
        $this->rates(['current' => -1])->assertSessionHasErrors('rates.current');
        $this->rates(['current' => 'abc'])->assertSessionHasErrors('rates.current');
        $this->rates(['current' => '1.23456'])->assertSessionHasErrors('rates.current');
        $this->rates(['current' => '0.5', '1_30_days' => ''])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $rates = ExpectedCreditLoss::rates(self::COMPANY);
        $this->assertSame(0.5, $rates['current']);
        $this->assertNull($rates['1_30_days']);
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $case = $this->setUpCase();
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'ecl-provision-preview', 'as_of_date' => self::DATE]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'ecl-provision-preview', 'as_of_date' => self::DATE]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $row = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), $case['thirty']['number']));
        $this->assertEquals([333.33, 8.33], [(float) str_replace(',', '', $row[3]), (float) str_replace(',', '', $row[5])]);
        $old = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), $case['old']['number']));
        $this->assertSame('', trim((string) $old[5]), 'Unknown is not written as 0');
        $this->assertStringContainsString('Unknown', (string) $old[6]);
        $summary = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Expected credit loss (known values only)');
        $this->assertEquals(101.66, round((float) $summary[1], 2));
    }

    public function test_other_companies_and_users_without_the_right_are_kept_out_and_changes_are_audited(): void
    {
        $case = $this->setUpCase();

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $this->assertStringNotContainsString($case['current']['number'], json_encode($this->report()));
        $this->get(route('double-entry.ecl.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('rates.current', null));

        $staff = User::forceCreate(['name' => 'ECL staff', 'email' => 'ecl-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff);
        $this->get(route('double-entry.ecl.index'))->assertForbidden();
        $this->rates(['current' => 50])->assertForbidden();
        $this->put(route('double-entry.ecl.switch'), ['enabled' => false])->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        $this->assertSame(1.0, ExpectedCreditLoss::rates(self::COMPANY)['current'], 'unchanged by others');
        $this->put(route('double-entry.ecl.switch'), ['enabled' => false])->assertSessionHasNoErrors();
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_number', 'like', 'Expected credit loss%')->orderBy('id')->get(['document_number', 'action', 'new_values'])->all();
        $this->assertSame(['Expected credit loss rates', 'Expected credit loss preview'], array_slice(array_column($audit, 'document_number'), -2));
        $this->assertSame('2.5', json_decode($audit[count($audit) - 2]->new_values, true)['ecl_rate_1_30_days']);
        $this->assertSame('', json_decode($audit[count($audit) - 2]->new_values, true)['ecl_rate_over_90_days'], 'not set is recorded as empty, not 0');
    }
}
