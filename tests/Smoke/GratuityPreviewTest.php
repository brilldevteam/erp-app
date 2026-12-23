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
use Workdo\DoubleEntry\Services\GratuityPreview;

/**
 * Shakir Step 5 stage S5 (PROVISIONAL): gratuity preview. Checks: off by default; the formula with
 * pro-rated and completed years and both daily-rate divisors; leaving dates; minimum service; scope;
 * missing or inconsistent data is Unknown (not 0) with "known values only" totals; formula validation;
 * screen/print/Excel parity; company isolation; employee and preview permissions; audit; nothing posted,
 * no payable, payroll and employees unchanged.
 *
 * Brill (664) has no real employees, so the fixtures below are the whole list.
 */
class GratuityPreviewTest extends TestCase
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
        setSetting(GratuityPreview::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function staff(array $permissions, string $name = 'Gratuity Staff'): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => $name, 'email' => 'grat-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()),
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
        $user = $this->staff([], 'GR '.$code);
        $id = DB::table('employees')->insertGetId($values + [
            'employee_id' => $code, 'user_id' => $user->id, 'creator_id' => $creator, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'user' => $user->id, 'code' => $code];
    }

    private function formula(array $values)
    {
        return $this->put(route('double-entry.gratuity.formula'), $values);
    }

    private function setUpCase(): array
    {
        $this->switchOn();
        $case = [
            'a' => $this->employee('GRA', ['date_of_joining' => '2029-01-01', 'basic_salary' => 3000, 'employment_type' => 'Full Time']),
            'b' => $this->employee('GRB', ['date_of_joining' => '2031-06-01', 'basic_salary' => 3000, 'employment_type' => 'Contract']),
            'c' => $this->employee('GRC', ['date_of_joining' => '2029-01-01', 'basic_salary' => 3000, 'employment_type' => 'Part Time']),
            'd' => $this->employee('GRD', ['date_of_joining' => '2029-01-01', 'basic_salary' => null, 'employment_type' => 'Full Time']),
            'e' => $this->employee('GRE', ['date_of_joining' => null, 'basic_salary' => 3000, 'employment_type' => 'Full Time']),
            'f' => $this->employee('GRF', ['date_of_joining' => '2029-01-01', 'date_of_birth' => '2030-01-01', 'basic_salary' => 3000, 'employment_type' => 'Full Time']),
            'g' => $this->employee('GRG', ['date_of_joining' => '2032-01-01', 'basic_salary' => 3000, 'employment_type' => 'Full Time']),
            'h' => $this->employee('GRH', ['date_of_joining' => '2030-01-01', 'basic_salary' => 3000, 'employment_type' => 'Full Time']),
        ];
        DB::table('terminations')->insert(['employee_id' => $case['h']['user'], 'termination_date' => '2031-07-01', 'reason' => 'QA', 'status' => 'approved',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        // A pending termination does not end the service.
        DB::table('terminations')->insert(['employee_id' => $case['a']['user'], 'termination_date' => '2031-03-01', 'reason' => 'QA', 'status' => 'pending',
            'creator_id' => self::COMPANY, 'created_by' => self::COMPANY, 'created_at' => now(), 'updated_at' => now()]);
        // Only employment types found on employee records can be put in scope.
        $this->formula(['days_per_year' => 21, 'divisor' => '30', 'minimum_years' => 1, 'partial_years' => 'prorate', 'types' => ['Full Time', 'Contract']])->assertSessionHasNoErrors();

        return $case;
    }

    private function report(string $date = self::DATE): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'gratuity-preview', 'as_of_date' => $date]))->assertOk()->json();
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
        $this->assertFalse(GratuityPreview::enabled(self::COMPANY));
        $this->get(route('double-entry.gratuity.index'))->assertOk();
        $this->formula(['days_per_year' => 21])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', $data['notes'][0]);
    }

    public function test_formula_service_dates_scope_and_unknown_data(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('payrolls')->count(), DB::table('payroll_entries')->count()];
        $case = $this->setUpCase();
        $employees = DB::table('employees')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray();
        $data = $this->report();

        // 2029-01-01 to 2031-12-31 = 1,094 days = 2.9973 years; 3,000 / 30 = 100 a day; 100 x 21 x 2.99726 = 6,294.25.
        $a = $this->row($data, 'GRA');
        $this->assertEquals([6294.25, 3000], [$a['amount'], $a['salary']]);
        $this->assertSame('2.9973', $a['years']);
        $this->assertSame('100.0000', $a['daily']);
        $this->assertSame('100.0000 x 21 x 2.9973', $a['workings']);
        $this->assertSame(self::DATE, $a['service_end'], 'a pending termination does not end the service');
        // Terminated on 2031-07-01: 546 days; 100 x 21 x 546 / 365 = 3,141.37.
        $h = $this->row($data, 'GRH');
        $this->assertEquals(3141.37, $h['amount']);
        $this->assertSame('2031-07-01 (Termination)', $h['service_end']);
        $b = $this->row($data, 'GRB');
        $this->assertEquals(0, $b['amount']);
        $this->assertStringContainsString('Below the minimum service of 1 years', $b['status']);
        $this->assertNull($this->row($data, 'GRC')['amount']);
        $this->assertStringContainsString('not in scope', $this->row($data, 'GRC')['status']);
        $this->assertStringContainsString('Joins after the date', $this->row($data, 'GRG')['status']);
        foreach (['GRD' => 'No basic salary', 'GRE' => 'No date of joining', 'GRF' => 'Date of birth is not before the date of joining'] as $code => $reason) {
            $row = $this->row($data, $code);
            $this->assertNull($row['amount'], $code.' is Unknown, not 0');
            $this->assertStringContainsString('Unknown: '.$reason, $row['status']);
        }
        $this->assertEquals(9435.62, collect($data['rows'])->firstWhere('employee', 'Total (known values only)')['amount']);
        $this->assertEquals(9435.62, $this->summary($data, 'Gratuity accrued (known values only)'));
        $this->assertEquals(3, $this->summary($data, 'Employees with Unknown gratuity'));
        $this->assertEquals(1, $this->summary($data, 'Below the minimum service'));
        $this->assertEquals(2, $this->summary($data, 'Not in scope'));
        $this->assertStringContainsString('monthly basic salary / 30', implode(' ', $data['notes']));
        $this->assertNotEmpty($a['_link']['employee'] ?? null, 'links to the employee');

        // Completed years only, and the calendar daily rate: 3,000 x 12 / 365 = 98.6301; x 21 x 2 = 4,142.47.
        $this->formula(['days_per_year' => 21, 'divisor' => '365', 'minimum_years' => 1, 'partial_years' => 'completed', 'types' => ['Full Time', 'Contract']])->assertSessionHasNoErrors();
        $a = $this->row($this->report(), 'GRA');
        $this->assertEquals(4142.47, $a['amount']);
        $this->assertSame('2.9973 (counted: 2)', $a['years']);

        // A formula field not set makes every in-scope amount Unknown.
        $this->formula(['days_per_year' => '', 'divisor' => '30', 'minimum_years' => 1, 'partial_years' => 'prorate', 'types' => ['Full Time', 'Contract']])->assertSessionHasNoErrors();
        $data = $this->report();
        $this->assertNull($this->row($data, 'GRA')['amount']);
        $this->assertStringContainsString('Formula not complete', $this->row($data, 'GRA')['status']);
        $this->assertEquals(0, $this->summary($data, 'Gratuity accrued (known values only)'));

        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('payrolls')->count(), DB::table('payroll_entries')->count()], 'nothing posted, no payroll change');
        $this->assertEquals($employees, DB::table('employees')->where('created_by', self::COMPANY)->orderBy('id')->get()->toArray(), 'employee records unchanged');
    }

    public function test_formula_is_validated_and_audited(): void
    {
        $this->switchOn();
        $this->employee('GRTYPE', ['employment_type' => 'Full Time']);
        $this->formula(['days_per_year' => 400])->assertSessionHasErrors('days_per_year');
        $this->formula(['days_per_year' => -1])->assertSessionHasErrors('days_per_year');
        $this->formula(['divisor' => '31'])->assertSessionHasErrors('divisor');
        $this->formula(['partial_years' => 'round'])->assertSessionHasErrors('partial_years');
        $this->formula(['types' => ['Pilot']])->assertSessionHasErrors('types.0');
        $this->formula(['days_per_year' => '21.5', 'divisor' => '30', 'minimum_years' => '', 'partial_years' => 'prorate', 'types' => ['Full Time']])->assertSessionHasNoErrors();
        Cache::forget('company_settings_'.self::COMPANY);
        $formula = GratuityPreview::formula(self::COMPANY);
        $this->assertSame([21.5, '30', null, 'prorate', ['Full Time']], array_values($formula));
        $audit = DB::table('audit_logs')->where('company_id', self::COMPANY)->where('document_number', 'Gratuity formula')->orderByDesc('id')->first();
        $values = json_decode($audit->new_values, true);
        $this->assertSame('21.5', $values[GratuityPreview::DAYS_PER_YEAR]);
        $this->assertSame('', $values[GratuityPreview::MINIMUM_YEARS], 'not set is recorded as empty, not 0');
        $this->assertSame(User::findOrFail(self::COMPANY)->name, $audit->user_name);
        $this->put(route('double-entry.gratuity.switch'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertSame('Gratuity preview', DB::table('audit_logs')->where('company_id', self::COMPANY)->orderByDesc('id')->value('document_number'));
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->setUpCase();
        $data = $this->report();
        $this->get(route('double-entry.reports.finance.print', ['report' => 'gratuity-preview', 'as_of_date' => self::DATE]))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->pluck('amount')->all() == collect($data['rows'])->pluck('amount')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'gratuity-preview', 'as_of_date' => self::DATE]))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $a = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), '(GRA)'));
        $this->assertEquals([3000, 6294.25], [(float) str_replace(',', '', $a[5]), (float) str_replace(',', '', $a[8])]);
        $d = $sheet->first(fn ($r) => str_contains((string) ($r[0] ?? ''), '(GRD)'));
        $this->assertSame('', trim((string) $d[8]), 'Unknown is not written as 0');
        $this->assertStringContainsString('Unknown', (string) $d[9]);
        $summary = $sheet->first(fn ($r) => ($r[0] ?? null) === 'Gratuity accrued (known values only)');
        $this->assertEquals(9435.62, round((float) $summary[1], 2));
    }

    public function test_company_isolation_and_permissions(): void
    {
        $this->setUpCase();

        // Another company sees only its own employees and its own formula.
        $this->switchOn(self::OTHER);
        $this->login(User::findOrFail(self::OTHER));
        $text = json_encode($this->report());
        $this->assertStringNotContainsString('GRA', $text);
        $this->get(route('double-entry.gratuity.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('formula.days_per_year', null));

        // Settings page needs the gratuity right.
        $this->login($this->staff(['manage-double-entry-reports', 'manage-employees', 'manage-any-employees']));
        $this->get(route('double-entry.gratuity.index'))->assertForbidden();
        $this->formula(['days_per_year' => 30])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows'], 'no gratuity right: no salaries');
        $this->assertStringContainsString('Employees are not shown', $data['notes'][0]);

        // Gratuity right without the right to see employees: no rows.
        $this->login($this->staff(['manage-double-entry-reports', 'manage-gratuity-preview']));
        $this->assertSame([], $this->report()['rows']);

        // Own employees only.
        $own = $this->staff(['manage-double-entry-reports', 'manage-gratuity-preview', 'manage-employees', 'manage-own-employees']);
        $this->employee('GROWN', ['date_of_joining' => '2029-01-01', 'basic_salary' => 3000, 'employment_type' => 'Full Time'], $own->id);
        $this->login($own);
        $codes = collect($this->report()['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(GROWN)', $codes);
        $this->assertStringNotContainsString('(GRA)', $codes);

        // All employees.
        $this->login($this->staff(['manage-double-entry-reports', 'manage-gratuity-preview', 'manage-employees', 'manage-any-employees']));
        $codes = collect($this->report()['rows'])->pluck('employee')->filter()->implode(' ');
        $this->assertStringContainsString('(GRA)', $codes);
        $this->assertStringContainsString('(GROWN)', $codes);
    }
}
