<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\Account\Models\FinanceProject;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\GroupTranslation;

/**
 * Phase 2 release check (security): the group reports added in E2a-E2c (translated trial balance, consolidated
 * statements, intercompany balances) never show a company that has not granted access, on screen, print or Excel:
 * not after the grant is revoked, not when the selection setting is forced, and not to staff without the group right.
 * Also checks that a formula-like name typed by a user is stored as text in a phase 2 Excel export.
 */
class Phase2ReportSecurityTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 664;      // Brill, QAR
    private const SISTER = 4;      // QAR
    private const STRANGER = 5928; // no grant

    private const REPORTS = ['translated-trial-balance', 'consolidated-financial-position', 'consolidated-income-statement', 'intercompany-balances'];

    private const PERIOD = ['from_date' => '2026-12-01', 'to_date' => '2026-12-31'];

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::SISTER, self::STRANGER] as $company) {
            Cache::forget('company_settings_'.$company);
            Cache::forget('company_settings_'.$company.'_public');
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function set(string $key, string $value, int $company): void
    {
        setSetting($key, $value, $company);
        Cache::forget('company_settings_'.$company);
    }

    /** The sister company grants the home company; the home company selects it and switches translation on. */
    private function group(): void
    {
        $this->login(self::SISTER);
        $this->set(GroupReporting::ENABLED, 'on', self::SISTER);
        $home = User::findOrFail(self::HOME);
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => $home->email, 'company_name' => $home->name])->assertSessionHasNoErrors();
        $this->login(self::HOME);
        $this->set(GroupReporting::ENABLED, 'on', self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => null])->assertSessionHasNoErrors();
    }

    /** Everything the report shows on screen (JSON), print and Excel, as text. */
    private function outputs(string $report): array
    {
        $query = ['report' => $report] + self::PERIOD;
        $json = $this->getJson(route('double-entry.reports.finance.show', $query));
        $print = $this->get(route('double-entry.reports.finance.print', $query));
        $excel = $this->get(route('double-entry.reports.finance.excel', $query));
        if ($json->status() === 403) {
            $this->assertSame(403, $print->status(), $report.' print');
            $this->assertSame(403, $excel->status(), $report.' excel');

            return ['json' => '', 'print' => '', 'excel' => ''];
        }
        $json->assertOk();
        $print->assertOk();
        $excel->assertOk();

        return [
            'json' => json_encode($json->json(), JSON_UNESCAPED_UNICODE),
            'print' => json_encode($print->viewData('page')['props']['report'] ?? [], JSON_UNESCAPED_UNICODE),
            'excel' => json_encode(IOFactory::load($excel->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false), JSON_UNESCAPED_UNICODE),
        ];
    }

    private function assertNoSister(string $context): void
    {
        $name = User::findOrFail(self::SISTER)->name;
        foreach (self::REPORTS as $report) {
            foreach ($this->outputs($report) as $kind => $text) {
                $this->assertStringNotContainsString($name, $text, "$context: $report $kind shows the sister company");
            }
        }
    }

    public function test_a_revoked_member_disappears_from_every_group_report_output(): void
    {
        $this->group();
        $name = User::findOrFail(self::SISTER)->name;
        foreach (['translated-trial-balance', 'consolidated-financial-position'] as $report) {
            foreach ($this->outputs($report) as $kind => $text) {
                $this->assertStringContainsString($name, $text, "$report $kind shows the member while the grant is active");
            }
        }

        $this->login(self::SISTER);
        $grant = GroupReportingGrant::active()->where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->firstOrFail();
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertRedirect();
        $this->login(self::HOME);
        $this->assertNoSister('after revoke');
    }

    public function test_a_forced_selection_without_a_grant_reads_nothing(): void
    {
        $this->assertFalse(GroupReportingGrant::active()->where('created_by', self::SISTER)->where('grantee_company_id', self::STRANGER)->exists());
        $this->login(self::STRANGER);
        $this->set(GroupReporting::ENABLED, 'on', self::STRANGER);
        $this->set(GroupTranslation::KEY, 'on', self::STRANGER);
        $this->set(GroupReporting::SELECTION, json_encode([self::STRANGER, self::SISTER]), self::STRANGER);
        $this->assertNoSister('forced selection');
    }

    public function test_staff_without_the_group_right_see_no_member(): void
    {
        $this->group();
        $id = DB::table('users')->insertGetId([
            'name' => 'Phase2 Staff', 'email' => 'p2sec-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::HOME, 'created_by' => self::HOME, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-double-entry-reports']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->assertNoSister('staff without manage-group-reporting');
    }

    public function test_a_formula_like_project_name_is_text_in_the_excel_export(): void
    {
        $this->login(self::SISTER);
        $formula = '=HYPERLINK("http://example.invalid","x")';
        $project = FinanceProject::forceCreate(['code' => 'P2SEC', 'name' => $formula, 'status' => 'active', 'creator_id' => self::SISTER, 'created_by' => self::SISTER]);
        $account = fn (string $code) => (int) DB::table('chart_of_accounts')->where('created_by', self::SISTER)->where('account_code', $code)->value('id');
        $journal = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'P2SEC-'.uniqid(), 'journal_date' => now()->toDateString(), 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0, 'description' => 'P2 security test',
            'total_debit' => 10, 'total_credit' => 10, 'status' => 'posted', 'creator_id' => self::SISTER, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[$account('5200'), 10, 0, $project->id], [$account('1000'), 0, 10, null]] as [$id, $dr, $cr, $tag]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $journal, 'description' => 'P2 security test', 'account_id' => $id, 'debit_amount' => $dr, 'credit_amount' => $cr,
                'project_id' => $tag, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now()]);
        }
        $file = $this->get(route('double-entry.reports.finance.excel', ['report' => 'project-profitability', 'from_date' => now()->startOfYear()->toDateString(), 'to_date' => now()->endOfYear()->toDateString()]))
            ->assertOk()->baseResponse->getFile()->getPathname();
        $found = 0;
        foreach (IOFactory::load($file)->getActiveSheet()->getRowIterator() as $row) {
            foreach ($row->getCellIterator() as $cell) {
                if (is_string($cell->getValue()) && str_contains($cell->getValue(), 'HYPERLINK')) {
                    $found++;
                    $this->assertNotSame('f', $cell->getDataType(), 'stored as a formula: '.$cell->getValue());
                }
            }
        }
        $this->assertGreaterThan(0, $found, 'the project name is in the export');
    }

    public function test_a_group_company_s_bank_numbers_are_masked_in_group_reports_and_the_map_page(): void
    {
        $this->group();
        $bank = (int) DB::table('bank_accounts')->where('created_by', self::SISTER)->whereNotNull('gl_account_id')->value('gl_account_id');
        $this->assertGreaterThan(0, $bank, 'the sister company has a bank GL account');
        DB::table('chart_of_accounts')->where('id', $bank)->update(['account_name' => 'Bank - 0123456789012']);
        $sales = (int) DB::table('chart_of_accounts')->where('created_by', self::SISTER)->where('account_code', '4100')->value('id');
        $journal = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'P2MASK-'.uniqid(), 'journal_date' => '2026-12-10', 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0, 'description' => 'P2 mask test',
            'total_debit' => 5, 'total_credit' => 5, 'status' => 'posted', 'creator_id' => self::SISTER, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[$bank, 5, 0], [$sales, 0, 5]] as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $journal, 'description' => 'P2 mask test', 'account_id' => $account, 'debit_amount' => $dr, 'credit_amount' => $cr,
                'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now()]);
        }

        // The home company's owner may see every bank record of the home company, never another company's numbers.
        foreach (array_merge(['group-report-preview'], self::REPORTS) as $report) {
            foreach ($this->outputs($report) as $kind => $text) {
                $this->assertStringNotContainsString('0123456789012', $text, "$report $kind shows the group company's full bank number");
            }
        }
        $this->assertStringContainsString('••••9012', $this->outputs('translated-trial-balance')['excel']);
        $page = json_encode($this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertOk()->viewData('page')['props'], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('0123456789012', $page);
        $this->assertStringContainsString('••••9012', $page);

        // The sister company still sees its own name in full.
        $this->login(self::SISTER);
        $this->assertSame('Bank - 0123456789012', \Workdo\DoubleEntry\Services\GroupReporting::safeAccountName(self::SISTER, $bank, 'Bank - 0123456789012'));
    }
}
