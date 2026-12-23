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
use Workdo\DoubleEntry\Models\IfrsLine;
use Workdo\DoubleEntry\Services\FinanceReports\LedgerHelper;
use Workdo\DoubleEntry\Services\IfrsMapping;

/**
 * Shakir Step 5 stage S1 (PROVISIONAL): statement lines and a manual mapping feed a preview only.
 * Checks: off by default, nothing mapped automatically, the preview equals the ledger, wrong statements are
 * refused, other companies and users without the right are kept out, audit rows, and no journal changes.
 */
class IfrsMappingTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;
    private const OTHER = 4;
    private const PERIOD = ['from_date' => '2026-01-01', 'to_date' => '2026-12-31'];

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
        setSetting(IfrsMapping::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function account(string $code, int $company = self::COMPANY): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    private function line(string $code, int $company = self::COMPANY): IfrsLine
    {
        return IfrsLine::where('created_by', $company)->where('code', $code)->firstOrFail();
    }

    private function report(): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'ifrs-statements-preview'] + self::PERIOD))->assertOk()->json();
    }

    private function row(array $data, string $code): array
    {
        return collect($data['rows'])->firstWhere('code', $code) ?? [];
    }

    private function summary(array $data, string $label)
    {
        return collect($data['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_nothing_can_change_and_the_preview_is_empty(): void
    {
        $this->assertFalse(IfrsMapping::enabled(self::COMPANY));
        $this->get(route('double-entry.ifrs-mapping.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->component('DoubleEntry/IfrsMapping/Index', false)->where('enabled', false));
        $this->post(route('double-entry.ifrs-mapping.lines.starter'))->assertForbidden();
        $this->post(route('double-entry.ifrs-mapping.lines.store'), ['statement' => 'sfp', 'section' => 'X', 'code' => 'X1', 'name' => 'X', 'presentation' => 'debit'])->assertForbidden();
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200'), 'ifrs_line_id' => null])->assertForbidden();
        $data = $this->report();
        $this->assertSame([], $data['rows']);
        $this->assertStringContainsString('switched off', implode(' ', $data['notes']));
        $this->assertSame(0, IfrsLine::where('created_by', self::COMPANY)->count());
    }

    public function test_starter_lines_add_names_only_and_map_nothing(): void
    {
        $this->switchOn();
        $this->post(route('double-entry.ifrs-mapping.lines.starter'))->assertSessionHasNoErrors();
        $this->assertSame(count(IfrsMapping::STARTER), IfrsLine::where('created_by', self::COMPANY)->count());
        $this->assertSame(0, DB::table('ifrs_account_mappings')->where('created_by', self::COMPANY)->count(), 'no account is mapped automatically');
        $this->post(route('double-entry.ifrs-mapping.lines.starter'));
        $this->assertSame(count(IfrsMapping::STARTER), IfrsLine::where('created_by', self::COMPANY)->count(), 'a second click adds nothing');

        $data = $this->report();
        $this->assertSame(0.0, (float) $this->row($data, 'SFP-INV')['amount']);
        $this->assertGreaterThan(0, $this->summary($data, 'Balance sheet accounts not mapped'));
    }

    public function test_the_preview_equals_the_ledger_and_lists_what_is_not_mapped(): void
    {
        $this->switchOn();
        $this->post(route('double-entry.ifrs-mapping.lines.starter'));
        $journals = [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()];
        $inventory = $this->account('1200');
        $sales = $this->account('4100');
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $inventory, 'ifrs_line_id' => $this->line('SFP-INV')->id])->assertSessionHasNoErrors();
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $sales, 'ifrs_line_id' => $this->line('PL-REV')->id])->assertSessionHasNoErrors();

        $ledger = app(LedgerHelper::class);
        $data = $this->report();
        $this->assertEquals(round($ledger->balancesAsOf('2026-12-31')[$inventory], 2), $this->row($data, 'SFP-INV')['amount'], 'debit-presented line = 1200 balance');
        $this->assertEquals(round(-($ledger->movements('2026-01-01', '2026-12-31')[$sales] ?? 0), 2), $this->row($data, 'PL-REV')['amount'], 'credit-presented line = sales for the period');
        $this->assertSame('1200', $this->row($data, 'SFP-INV')['accounts']);
        $this->assertNotNull($this->row($data, 'SFP-INV')['_drill']['amount'] ?? null, 'the line drills down to its ledger lines');

        $profit = round($ledger->profit('2026-01-01', '2026-12-31'), 2);
        $this->assertEquals($profit, $this->summary($data, 'Profit per ledger'), 'same profit as the existing Profit & Loss uses');
        $this->assertEquals($this->row($data, 'PL-REV')['amount'], $this->summary($data, 'Profit from mapped lines'));
        $unmappedPl = collect($data['rows'])->filter(fn ($r) => ($r['_style'] ?? null) === 'warning' && isset($r['code']) && (int) $r['code'] >= 4000 && (int) $r['code'] < 7000)->sum('debit_credit');
        $gap = collect($data['rows'])->first(fn ($r) => str_starts_with($r['line'] ?? '', 'Profit per ledger less'))['amount'];
        $this->assertEquals(round(-$unmappedPl, 2), round($gap, 2), 'the profit gap is exactly the unmapped income and expense');
        $this->assertFalse(collect($data['rows'])->contains(fn ($r) => ($r['code'] ?? null) === '1200' && ($r['section'] ?? null) === 'Not mapped'));

        // Print and Excel show the same figures.
        $this->get(route('double-entry.reports.finance.print', ['report' => 'ifrs-statements-preview'] + self::PERIOD))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'ifrs-statements-preview'] + self::PERIOD))->assertOk();
        $sheet = collect(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $inv = $sheet->first(fn ($r) => in_array('SFP-INV', $r, true));
        $this->assertEquals($this->row($data, 'SFP-INV')['amount'], $inv[4]);

        $this->assertSame($journals, [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()], 'no journal created or changed');
    }

    public function test_wrong_statement_line_in_use_and_other_companies_are_refused(): void
    {
        $this->switchOn();
        $this->post(route('double-entry.ifrs-mapping.lines.starter'));
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('4100'), 'ifrs_line_id' => $this->line('SFP-INV')->id])
            ->assertSessionHasErrors('ifrs_line_id');
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200'), 'ifrs_line_id' => $this->line('PL-REV')->id])
            ->assertSessionHasErrors('ifrs_line_id');

        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200'), 'ifrs_line_id' => $this->line('SFP-INV')->id]);
        $this->delete(route('double-entry.ifrs-mapping.lines.destroy', $this->line('SFP-INV')))->assertSessionHasErrors('line');
        $this->put(route('double-entry.ifrs-mapping.lines.update', $this->line('SFP-INV')), ['statement' => 'pl', 'section' => 'Revenue', 'code' => 'SFP-INV', 'name' => 'x', 'presentation' => 'credit'])
            ->assertSessionHasErrors('statement');
        $this->post(route('double-entry.ifrs-mapping.lines.store'), ['statement' => 'sfp', 'section' => 'X', 'code' => 'sfp-inv', 'name' => 'Dup', 'presentation' => 'debit'])
            ->assertSessionHasErrors('code');

        // Another company: its own lines only; ours cannot be used, changed or seen.
        $other = User::findOrFail(self::OTHER);
        $this->switchOn(self::OTHER);
        $this->login($other);
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200', self::OTHER) ?: 1, 'ifrs_line_id' => $this->line('SFP-CASH')->id])
            ->assertSessionHasErrors();
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $this->account('1200'), 'ifrs_line_id' => null])->assertSessionHasErrors('account_id');
        $this->put(route('double-entry.ifrs-mapping.lines.update', $this->line('SFP-CASH')), ['statement' => 'sfp', 'section' => 'X', 'code' => 'Y', 'name' => 'Y', 'presentation' => 'debit'])->assertNotFound();
        $this->delete(route('double-entry.ifrs-mapping.lines.destroy', $this->line('SFP-CASH')))->assertNotFound();
        $this->get(route('double-entry.ifrs-mapping.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('lines', []));
        $this->assertStringNotContainsString('SFP-INV', json_encode($this->report()));
    }

    public function test_a_user_without_the_right_is_kept_out_and_changes_are_audited(): void
    {
        $this->switchOn();
        $staff = User::forceCreate(['name' => 'IFRS staff', 'email' => 'ifrs-staff-'.uniqid().'@example.test', 'password' => bcrypt(str()->random(32)),
            'type' => 'staff', 'created_by' => self::COMPANY, 'creator_id' => self::COMPANY, 'email_verified_at' => now()]);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff);
        $this->get(route('double-entry.ifrs-mapping.index'))->assertForbidden();
        $this->post(route('double-entry.ifrs-mapping.lines.starter'))->assertForbidden();
        $this->put(route('double-entry.ifrs-mapping.switch'), ['enabled' => false])->assertForbidden();

        $this->login(User::findOrFail(self::COMPANY));
        $this->post(route('double-entry.ifrs-mapping.lines.store'), ['statement' => 'sfp', 'section' => 'Current assets', 'code' => 'qa-cash', 'name' => 'QA cash', 'presentation' => 'debit'])
            ->assertSessionHasNoErrors();
        $line = $this->line('QA-CASH');
        $account = $this->account('1010');
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $account, 'ifrs_line_id' => $line->id]);
        $this->put(route('double-entry.ifrs-mapping.accounts.map'), ['account_id' => $account, 'ifrs_line_id' => null]);
        $this->delete(route('double-entry.ifrs-mapping.lines.destroy', $line))->assertSessionHasNoErrors();
        $this->put(route('double-entry.ifrs-mapping.switch'), ['enabled' => false])->assertSessionHasNoErrors();
        $this->assertFalse(IfrsMapping::enabled(self::COMPANY));

        $actions = DB::table('audit_logs')->where('company_id', self::COMPANY)->whereIn('document_type', ['ifrs_line', 'ifrs_mapping', 'setting'])
            ->orderBy('id')->get(['document_type', 'action'])->map(fn ($r) => $r->document_type.' '.$r->action)->all();
        $this->assertSame(['ifrs_line created', 'ifrs_mapping created', 'ifrs_mapping deleted', 'ifrs_line deleted', 'setting changed'], array_values(array_slice($actions, -5)));
    }
}
