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
use Workdo\DoubleEntry\Services\PensionPreview;

/**
 * Shakir Step 5 stage S6 (PROVISIONAL): pension contribution preview. Checks: off by default; contributions
 * from rates and the nationality on the employee record; missing nationality, salary, rates or scope is
 * Unknown (not 0) with "known values only" totals; other nationalities and employees not in service are
 * listed but not counted; settings validation and audit; screen/print/Excel parity; company isolation;
 * employee and preview permissions; nothing posted, payroll and employees unchanged.
 */
class PensionPreviewTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const DATE = '2031-12-31';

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
        setSetting(PensionPreview::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions, string $name = 'Pension Staff'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'pens-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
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

    private function employee(string $code, array $values, int $creator = self::COMPANY): array
    {
        $user = $this->staff([], 'PN '.$code);
        $id = DB::table('employees')->insertGetId($values + [
            'employee_id' => $code, 'user_id' => $user->id, 'creator_id' => $creator, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'user' => $user->id, 'code' => $code];
    }

    private function settings(array $values)
    {
        return $this->put(route('double-entry.pension.settings'), $values);
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $case = [
            'a' => $this->employee('PNA', ['date_of_joining' => '2029-01-01', 'basic_salary' => 10000, 'nationality_code' => 'QA']),
            'b' => $this->employee('PNB', ['date_of_joining' => '2029-01-01', 'basic_salary' => 4000, 'nationality_code' => 'LK']),
            'c' => $this->employee('PNC', ['date_of_joining' => '2029-01-01', 'basic_salary' => 5000, 'nationality_code' => null]),
            'd' => $this->employee('PND', ['date_of_joining' => '2029-01-01', 'basic_salary' => null, 'nationality_code' => 'QA']),
            'e' => $this->employee('PNE', ['date_of_joining' => '2032-01-01', 'basic_salary' => 8000, 'nationality_code' => 'QA']),
            'f' => $this->employee('PNF', ['date_of_joining' => '2029-01-01', 'basic_salary' => 6000, 'nationality_code' => 'QA']),
            'g' => $this->employee('PNG', ['date_of_joining' => '2029-01-01', 'basic_salary' => 3333.33, 'nationality_code' => 'QA']),
        ];
        DB::table('resignations')->insert(['employee_id' => $case['f']['user'], 'last_working_date' => '2031-06-30', 'reason' => 'QA',
            'status' => 'accepted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        $this->settings(['nationalities' => ['qa'], 'employee_rate' => 7, 'employer_rate' => 14])->assertSessionHasNoErrors();

        return $case;
    }

    private function report(string $date = self::DATE): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'pension-preview', 'as_of_date' => $date]))->assertOk()->json();
    }

    private function row(array $data, string $code): array
    {
        return collect($data['rows'])->first(fn ($r) => str_contains($r['employee'] ?? '', '('.$code.')')) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_nothing_can_change_and_the_preview_is_empty(): void
    {
        $this->assertFalse(PensionPreview::enabled(self::COMPANY));
        $this->get(route('double-entry.pension.index'))->assertOk();
        $this->settings(['employee_rate' => 5])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_contributions_scope_and_unknown_data(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('payrolls')->count(), DB::table('payroll_entries')->count()];
        $this->setUpCase();
        $employees = DB::table('employees')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray();
        $data = $this->report();

        $a = $this->row($data, 'PNA');
        $this->assertEquals([700, 1400, 2100], [$a['employee_part'], $a['employer_part'], $a['total']]);
        $this->assertSame('QA', $a['nationality']);
        // Rounding per employee: 3,333.33 x 7% = 233.3331 -> 233.33; x 14% = 466.6662 -> 466.67.
        $g = $this->row($data, 'PNG');
        $this->assertEquals([233.33, 466.67, 700.00], [$g['employee_part'], $g['employer_part'], $g['total']]);
        $this->assertStringContainsString('Nationality not in scope', $this->row($data, 'PNB')['status']);
        $this->assertArrayNotHasKey('total', $this->row($data, 'PNB'));
        foreach (['PNC' => 'No nationality on the employee record', 'PND' => 'No basic salary'] as $code => $reason) {
            $row = $this->row($data, $code);
            $this->assertArrayNotHasKey('total', $row, $code.' is Unknown, not 0');
            $this->assertStringContainsString('Unknown: '.$reason, $row['status']);
        }
        $this->assertStringContainsString('Joins after the date', $this->row($data, 'PNE')['status']);
        $this->assertStringContainsString('Left on 2031-06-30', $this->row($data, 'PNF')['status']);
        $total = collect($data['rows'])->firstWhere('employee', 'Total (known values only)');
        $this->assertEquals([933.33, 1866.67, 2800.00], [$total['employee_part'], $total['employer_part'], $total['total']]);
        $this->assertEquals(933.33, $this->summary($data, 'Employee contributions (known values only)'));
        $this->assertEquals(1866.67, $this->summary($data, 'Employer contributions (known values only)'));
        $this->assertEquals(2, $this->summary($data, 'Employees with Unknown contribution'));
        $this->assertEquals(1, $this->summary($data, 'Nationality not in scope'));
        $this->assertEquals(2, $this->summary($data, 'Not in service on the date'));
        $this->assertStringContainsString('employee 7%, employer 14%', implode(' ', $data['notes']));
        $this->assertNotEmpty($a['_link']['employee'] ?? null);

        // Before the resignation, PNF is in service.
        $this->assertEquals(1260, $this->row($this->report('2031-06-15'), 'PNF')['total']);

        // A rate not set makes every in-scope contribution Unknown; scope not set too.
        $this->settings(['nationalities' => ['QA'], 'employee_rate' => '', 'employer_rate' => 14])->assertSessionHasNoErrors();
        $data = $this->report();
        $this->assertStringContainsString('Rates not set', $this->row($data, 'PNA')['status']);
        $this->assertEquals(0, $this->summary($data, 'Employee contributions (known values only)'));
        $this->settings(['nationalities' => [], 'employee_rate' => 7, 'employer_rate' => 14])->assertSessionHasNoErrors();
        $data = $this->report();
        $this->assertStringContainsString('Nationalities in scope not set', $this->row($data, 'PNA')['status']);
        $this->assertStringContainsString('Nationalities in scope not set', $this->row($data, 'PNB')['status'], 'no scope: not counted as out of scope either');

        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('payrolls')->count(), DB::table('payroll_entries')->count()], 'nothing posted, no payroll change');
        $this->assertEquals($employees, DB::table('employees')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray(), 'employee records unchanged');
    }

    public function test_settings_are_validated_and_audited(): void
    {
        $this->switchOn();
        $this->settings(['employee_rate' => 101])->assertSessionHasErrors('employee_rate');
        $this->settings(['employer_rate' => -1])->assertSessionHasErrors('employer_rate');
        $this->settings(['nationalities' => ['QAT']])->assertSessionHasErrors('nationalities.0');
        $this->settings(['nationalities' => ['qa', 'QA'], 'employee_rate' => '7.5', 'employer_rate' => ''])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $this->assertSame([['QA'], 7.5, null], array_values(PensionPreview::settings(self::COMPANY)));
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_number', 'Pension rates')->orderByDesc('id')->first();
        $values = json_decode($audit->new_values, true);
        $this->assertSame('7.5', $values[PensionPreview::EMPLOYEE_RATE]);
        $this->assertSame('', $values[PensionPreview::EMPLOYER_RATE], 'not set is recorded as empty, not 0');
        $this->assertSame(User::findOrFail(self::COMPANY)->name, $audit->user_name);
        $this->put(route('double-entry.pension.switch'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertSame('Pension preview', DB::table('audit_logs')->where('company_id', self::COMPANY)->orderByDesc('id')->value('document_number'));
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->setUpCase();
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'pension-preview', 'as_of_date' => self::DATE]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->pluck('total')->all() == collect($data['rows'])->pluck('total')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'pension-preview', 'as_of_date' => self::DATE]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $a = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), '(PNA)'));
        $this->assertEquals([10000, 700, 1400, 2100], [$num($a[3]), $num($a[4]), $num($a[5]), $num($a[6])]);
        $c = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), '(PNC)'));
        $this->assertSame('', trim((string) $c[6]), 'Unknown is not written as 0');
        $this->assertStringContainsString('Unknown', (string) $c[7]);
        $summary = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Employer contributions (known values only)');
        $this->assertEquals(1866.67, round((float) $summary[1], 2));
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->setUpCase();

        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $this->assertStringNotContainsString('PNA', json_encode($this->report()));
        $this->get(route('double-entry.pension.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('settings.employee_rate', null));

        $this->login($this->staff(['manage-double-entry-reports', 'manage-employees', 'manage-any-employees']));
        $this->get(route('double-entry.pension.index'))->assertForbidden();
        $this->settings(['employee_rate' => 5])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows'], 'no pension right: no salaries');
        $this->assertStringContainsString('Employees are not shown', $data['notes'][0]);
        $excel = $this->get(route('double-entry.reports.finance.excel', ['report' => 'pension-preview', 'as_of_date' => self::DATE]))->assertOk();
        $text = json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $this->assertStringNotContainsString('PNA', $text, 'Excel has no employee rows either');
        $this->assertStringNotContainsString('10000', $text);

        $this->login($this->staff(['manage-double-entry-reports', 'manage-pension-preview']));
        $this->assertSame([], $this->report()['rows']);

        $own = $this->staff(['manage-double-entry-reports', 'manage-pension-preview', 'manage-employees', 'manage-own-employees']);
        $this->employee('PNOWN', ['date_of_joining' => '2029-01-01', 'basic_salary' => 1000, 'nationality_code' => 'QA'], $own->id);
        $this->login($own);
        $codes = collect($this->report()['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(PNOWN)', $codes);
        $this->assertStringNotContainsString('(PNA)', $codes);

        $this->login($this->staff(['manage-double-entry-reports', 'manage-pension-preview', 'manage-employees', 'manage-any-employees']));
        $codes = collect($this->report()['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(PNA)', $codes);
        $this->assertStringContainsString('(PNOWN)', $codes);
    }
}
