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
use Workdo\DoubleEntry\Services\WpsReconciliation;

/**
 * Shakir Step 5 stage S7 (PROVISIONAL): read-only payroll-to-bank (WPS) reconciliation. Checks: off by
 * default; line matching against bank payment records and salary journals; payroll header totals against
 * lines; cancelled payrolls not counted; missing QID and bank details; employees with no payroll line; QID
 * and bank numbers never shown on screen, print or Excel; screen/print/Excel parity; company isolation;
 * permissions (including "own employees", which hides payroll totals); nothing changed.
 *
 * Brill (664) has no real employees or payrolls, so the fixtures below are the whole list.
 */
class WpsReconciliationTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const FROM = '2031-01-01';
    private const TO = '2031-01-31';
    private const QID = 'QID12345678';
    private const ACCOUNT = 'ACCT99887766';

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
        setSetting(WpsReconciliation::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions, string $name = 'WPS Staff'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'wps-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
            'type' => 'staff', 'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        if ($permissions !== []) {
            $user->givePermissionTo($permissions);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function employee(string $code, array $values = [], int $creator = self::COMPANY): array
    {
        $user = $this->staff([], 'WP '.$code);
        $id = DB::table('employees')->insertGetId($values + [
            'employee_id' => $code, 'user_id' => $user->id, 'date_of_joining' => '2030-01-01', 'qid_number' => self::QID,
            'bank_name' => 'QNB', 'account_holder_name' => 'Holder', 'account_number' => self::ACCOUNT, 'bank_identifier_code' => 'QNBAQAQA',
            'creator_id' => $creator, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'user' => $user->id];
    }

    private function payroll(string $title, array $values = []): int
    {
        return DB::table('payrolls')->insertGetId($values + [
            'title' => $title, 'pay_period_start' => '2031-01-01', 'pay_period_end' => '2031-01-31', 'pay_date' => '2031-01-31',
            'status' => 'completed', 'is_payroll_paid' => 'unpaid', 'total_net_pay' => 0, 'bank_account_id' => 25,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function line(int $payroll, array $employee, float $net, string $status, ?float $bankPaid = null, bool $journal = false): int
    {
        $id = DB::table('payroll_entries')->insertGetId([
            'payroll_id' => $payroll, 'employee_id' => $employee['user'], 'net_pay' => $net, 'basic_salary' => $net, 'gross_pay' => $net, 'status' => $status,
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if ($bankPaid !== null) {
            DB::table('bank_transactions')->insert(['bank_account_id' => 25, 'transaction_date' => '2031-01-31', 'transaction_type' => 'debit', 'reference_number' => 'PAYROLL-'.$id,
                'description' => 'Salary Payment', 'amount' => $bankPaid, 'running_balance' => 0, 'transaction_status' => 'cleared', 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }
        if ($journal) {
            DB::table('journal_entries')->insert(['journal_number' => 'JE-WPS-'.$id, 'journal_date' => '2031-01-31', 'entry_type' => 'automatic', 'reference_type' => 'payroll', 'reference_id' => $id,
                'description' => 'Salary Payment', 'total_debit' => $net, 'total_credit' => $net, 'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $e = [
            'a' => $this->employee('WPA'),
            'b' => $this->employee('WPB', ['qid_number' => null, 'account_number' => '']),
            'c' => $this->employee('WPC'),
            'd' => $this->employee('WPD'),
            'e' => $this->employee('WPE'),
            'f' => $this->employee('WPF', ['date_of_joining' => '2032-01-01']),
        ];
        $p1 = $this->payroll('January 2031', ['total_net_pay' => 2700]);
        $this->line($p1, $e['a'], 1000, 'paid', 1000, true);
        $this->line($p1, $e['b'], 800, 'paid', 750, true);
        $this->line($p1, $e['c'], 500, 'paid');
        $this->line($p1, $e['d'], 300, 'unpaid');
        $p2 = $this->payroll('Cancelled run', ['status' => 'cancelled', 'total_net_pay' => 999]);
        $this->line($p2, $e['a'], 999, 'paid', 999, true);
        $this->payroll('Paid without lines', ['is_payroll_paid' => 'paid', 'total_net_pay' => 100, 'bank_account_id' => null]);
        $this->payroll('Outside the period', ['pay_date' => '2031-02-28', 'total_net_pay' => 5]);

        return $e;
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'wps-reconciliation', 'from_date' => self::FROM, 'to_date' => self::TO]))->assertOk()->json();
    }

    private function row(array $data, string $code, int $nth = 0): array
    {
        return collect($data['rows'])->filter(fn ($r) => str_contains($r['employee'] ?? '', '('.$code.')'))->values()->get($nth) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_and_the_preview_is_empty(): void
    {
        $this->assertFalse(WpsReconciliation::enabled(self::COMPANY));
        $this->get(route('double-entry.wps.index'))->assertOk();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_lines_payrolls_and_employee_details_are_reconciled(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('bank_transactions')->count(), DB::table('payrolls')->get()->toArray(), DB::table('payroll_entries')->get()->toArray()];
        $this->setUpCase();
        $snapshot = [DB::table('journal_entries')->count(), DB::table('bank_transactions')->count(), DB::table('payrolls')->get()->toArray(), DB::table('payroll_entries')->get()->toArray()];
        $data = $this->report();

        $this->assertSame('Matched', $this->row($data, 'WPA')['status']);
        $this->assertSame(['On file', 'Complete'], [$this->row($data, 'WPA')['qid'], $this->row($data, 'WPA')['bank']]);
        $b = $this->row($data, 'WPB');
        $this->assertSame('Bank payment differs from net pay', $b['status']);
        $this->assertEquals([800, 750, 50], [$b['net'], $b['paid'], $b['difference']]);
        $this->assertSame(['Missing', 'Missing: account number'], [$b['qid'], $b['bank']]);
        $c = $this->row($data, 'WPC');
        $this->assertSame('Marked paid, no bank payment record; No posted salary journal', $c['status']);
        $this->assertNull($c['paid'], 'no bank record is blank, not 0');
        $this->assertSame('Not paid yet', $this->row($data, 'WPD')['status']);
        $this->assertSame('No payroll line', $this->row($data, 'WPE')['status']);
        $this->assertSame([], $this->row($data, 'WPF'), 'joins after the period');

        $rows = collect($data['rows']);
        $p1 = $rows->first(fn ($r) => str_starts_with($r['payroll'] ?? '', 'Payroll total') && str_contains($r['status'] ?? '', 'differs'));
        $this->assertEquals([2700, 100], [$p1['net'], $p1['difference']]);
        $this->assertStringContainsString('Payroll total 2,700.00 differs from its lines 2,600.00', $p1['status']);
        $this->assertNotNull($rows->first(fn ($r) => str_contains($r['status'] ?? '', 'Marked paid but has no payroll lines') && str_contains($r['status'], 'No bank account chosen')));
        $this->assertNotNull($rows->first(fn ($r) => str_contains($r['status'] ?? '', 'Cancelled: not counted')));
        $this->assertNull($rows->first(fn ($r) => str_contains($r['payroll'] ?? '', 'Outside the period')));

        $this->assertEquals(3, $this->summary($data, 'Payrolls in the period'));
        $this->assertEquals(4, $this->summary($data, 'Payroll lines'), 'the cancelled payroll line is not counted');
        $this->assertEquals(2600, $this->summary($data, 'Net pay on payroll lines'));
        $this->assertEquals(2800, $this->summary($data, 'Net pay on payroll totals'));
        $this->assertEquals(2, $this->summary($data, 'Payrolls that need a look'));
        $this->assertEquals(1750, $this->summary($data, 'Paid per bank records'));
        $this->assertEquals(550, $this->summary($data, 'Difference: paid lines less bank records'));
        $this->assertEquals([1, 2, 1, 1, 1, 1], [
            $this->summary($data, 'Lines matched'), $this->summary($data, 'Lines not matched'), $this->summary($data, 'Lines not paid yet'),
            $this->summary($data, 'Employees with no payroll line'), $this->summary($data, 'Employees missing a QID'), $this->summary($data, 'Employees missing bank details'),
        ]);
        $total = $rows->firstWhere('_style', 'subtotal');
        $this->assertEquals([2600, 1750, 550], [$total['net'], $total['paid'], $total['difference']]);

        $json = json_encode($data);
        $this->assertStringNotContainsString(self::QID, $json);
        $this->assertStringNotContainsString(self::ACCOUNT, $json);
        $this->assertStringNotContainsString('QNBAQAQA', $json);
        $this->assertEquals($snapshot, [DB::table('journal_entries')->count(), DB::table('bank_transactions')->count(), DB::table('payrolls')->get()->toArray(), DB::table('payroll_entries')->get()->toArray()], 'nothing changed by the report');
        $this->assertNotSame($before, $snapshot);
    }

    public function test_screen_print_and_excel_agree_and_hide_numbers(): void
    {
        $this->setUpCase();
        $data = $this->report();
        $params = ['report' => 'wps-reconciliation', 'from_date' => self::FROM, 'to_date' => self::TO];
        $print = $this->get(route('double-entry.reports.finance.print', $params))->assertOk();
        $print->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
            ->where('report.rows', fn ($rows) => collect($rows)->pluck('status')->all() == collect($data['rows'])->pluck('status')->all()));
        $this->assertStringNotContainsString(self::ACCOUNT, $print->getContent());
        $this->assertStringNotContainsString(self::QID, $print->getContent());
        $response = $this->get(route('double-entry.reports.finance.excel', $params))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $text = json_encode($sheet->all());
        $this->assertStringNotContainsString(self::ACCOUNT, $text);
        $this->assertStringNotContainsString(self::QID, $text);
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $b = $sheet->first(fn ($r) => str_contains((string) ($r[1] ?? ''), '(WPB)'));
        $this->assertEquals([800, 750, 50], [$num($b[4]), $num($b[5]), $num($b[6])]);
        $this->assertSame('Missing: account number', $b[3]);
        $c = $sheet->first(fn ($r) => str_contains((string) ($r[1] ?? ''), '(WPC)'));
        $this->assertSame('', trim((string) $c[5]), 'no bank record is blank, not 0');
        $summary = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Difference: paid lines less bank records');
        $this->assertEquals(550, round((float) $summary[1], 2));
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->setUpCase();

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $text = json_encode($this->report());
        $this->assertStringNotContainsString('WPA', $text);
        $this->assertStringNotContainsString('January 2031', $text);

        $base = ['manage-double-entry-reports', 'manage-employees', 'manage-any-employees', 'manage-payrolls'];
        $this->login($this->staff($base));
        $this->get(route('double-entry.wps.index'))->assertForbidden();
        $this->put(route('double-entry.wps.switch'), ['enabled' => false])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows'], 'no WPS right: no rows');
        $this->assertStringContainsString('Payroll lines are not shown', $data['notes'][0]);
        $excel = $this->get(route('double-entry.reports.finance.excel', ['report' => 'wps-reconciliation', 'from_date' => self::FROM, 'to_date' => self::TO]))->assertOk();
        $this->assertStringNotContainsString('WPA', json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false)));

        $this->login($this->staff(['manage-double-entry-reports', 'manage-wps-preview', 'manage-employees', 'manage-any-employees']));
        $this->assertSame([], $this->report()['rows'], 'no payroll right: no rows');

        // Own employees only: payroll totals are hidden because they include other employees.
        $own = $this->staff(['manage-double-entry-reports', 'manage-wps-preview', 'manage-payrolls', 'manage-employees', 'manage-own-employees']);
        $mine = $this->employee('WPOWN', [], $own->id);
        $this->line(DB::table('payrolls')->where('created_by', self::COMPANY)->where('title', 'January 2031')->value('id'), $mine, 400, 'paid', 400, true);
        $this->login($own);
        $data = $this->report();
        $codes = collect($data['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(WPOWN)', $codes);
        $this->assertStringNotContainsString('(WPA)', $codes);
        $this->assertNull(collect($data['rows'])->first(fn ($r) => str_starts_with($r['payroll'] ?? '', 'Payroll total')), 'no payroll totals');
        $this->assertNull($this->summary($data, 'Net pay on payroll totals'));
        $this->assertEquals(400, $this->summary($data, 'Net pay on payroll lines'));

        $this->login($this->staff(['manage-double-entry-reports', 'manage-wps-preview', 'manage-payrolls', 'manage-employees', 'manage-any-employees']));
        $codes = collect($this->report()['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(WPA)', $codes);
        $this->assertStringContainsString('(WPOWN)', $codes);
    }

    public function test_switch_is_audited(): void
    {
        $this->put(route('double-entry.wps.switch'), ['enabled' => true])->assertSessionHasNoErrors();
        $this->assertTrue(WpsReconciliation::enabled(self::COMPANY));
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->orderByDesc('id')->first();
        $this->assertSame('WPS preview', $audit->document_number);
        $this->assertSame('on', json_decode($audit->new_values, true)[WpsReconciliation::ENABLED]);
    }
}
