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
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupReporting;

/**
 * Shakir Step 5 stage S10 (PROVISIONAL): read-only group report across explicitly selected companies.
 * Checks: off by default and changes refused while off; a company can be selected only after it grants access,
 * and drops out at once when the grant is revoked; each company's figures, the combined column (same currency
 * only, sum of the rounded figures), not-mapped accounts and other-currency companies are shown and never added
 * as zero; screen/print/Excel parity; permissions, company isolation and audit; nothing is posted.
 */
class GroupReportingTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 664;      // Brill, QAR
    private const SISTER = 4;      // QAR
    private const USD = 148;       // NABCO, USD
    private const STRANGER = 5928; // no grant

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::SISTER, self::USD, self::STRANGER] as $company) {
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

    private function switchOn(int $company): void
    {
        setSetting(GroupReporting::ENABLED, 'on', $company);
        Cache::forget('company_settings_'.$company);
    }

    private function account(int $company, string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->value('id');
    }

    /** A posted journal of the company: Dr $debit / Cr $credit. */
    private function journal(int $company, int $debit, int $credit, float $amount, string $date = '2026-12-10'): void
    {
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'S10-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => 'manual', 'reference_id' => 0, 'description' => 'S10 test',
            'total_debit' => $amount, 'total_credit' => $amount, 'status' => 'posted', 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([[$debit, $amount, 0], [$credit, 0, $amount]] as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'description' => 'S10 test', 'account_id' => $account, 'debit_amount' => $dr, 'credit_amount' => $cr, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** The company with id $grantor grants the home company access (logged in as the grantor). */
    private function grant(int $grantor, int $grantee = self::HOME): void
    {
        $this->login($grantor);
        $this->switchOn($grantor);
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient($grantee))->assertSessionHasNoErrors();
        $this->assertTrue(GroupReportingGrant::active()->where('created_by', $grantor)->where('grantee_company_id', $grantee)->exists(), 'grant saved');
    }

    private function recipient(int $company): array
    {
        $user = User::findOrFail($company);

        return ['email' => $user->email, 'company_name' => $user->name];
    }

    private function report(array $query = ['from_date' => '2026-12-01', 'to_date' => '2026-12-31']): array
    {
        return $this->getJson(route('double-entry.reports.finance.show', ['report' => 'group-report-preview'] + $query))->assertOk()->json();
    }

    private function row(array $report, string $code): ?array
    {
        return collect($report['rows'])->first(fn ($r) => ($r['code'] ?? null) === $code && ($r['section'] ?? null) !== 'Not mapped');
    }

    private function summary(array $report, string $label): mixed
    {
        return collect($report['summary'])->firstWhere('label', $label)['value'] ?? null;
    }

    public function test_off_by_default_and_changes_refused_while_off(): void
    {
        $this->login(self::HOME);
        $this->assertFalse(GroupReporting::enabled(self::HOME));
        $this->get(route('double-entry.group-reporting.index'))->assertOk();
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME]])->assertSessionHasErrors('enabled');
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient(self::SISTER))->assertSessionHasErrors('enabled');
        $this->assertSame([], $this->report()['rows']);
        $this->assertSame(0, GroupReportingGrant::count() - GroupReportingGrant::where('created_at', '<', now()->subYear())->count());
    }

    public function test_selection_needs_a_grant_and_a_revoked_grant_drops_the_company(): void
    {
        $before = [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()];
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasErrors('companies');
        $this->assertSame([], GroupReporting::selection(self::HOME));

        $this->grant(self::SISTER);
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient(self::HOME))->assertSessionHasErrors('email');    // twice
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient(self::SISTER))->assertSessionHasErrors('email');  // itself

        $this->login(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $report = $this->report();
        $keys = array_column($report['columns'], 'key');
        $this->assertContains('c'.self::HOME, $keys);
        $this->assertContains('c'.self::SISTER, $keys);
        $this->assertSame(2, $this->summary($report, 'Companies in the combined column'));

        // The other company revokes: it drops out at once and is reported as no longer shared, not as zero.
        $this->login(self::SISTER);
        $grant = GroupReportingGrant::where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->firstOrFail();
        $this->login(self::HOME);
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertNotFound();       // not ours to revoke
        $this->login(self::SISTER);
        setSetting(GroupReporting::ENABLED, 'off', self::SISTER);
        Cache::forget('company_settings_'.self::SISTER);
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertRedirect();       // allowed while off
        $this->assertNotNull($grant->fresh()->revoked_at);
        $this->login(self::HOME);
        $report = $this->report();
        $this->assertNotContains('c'.self::SISTER, array_column($report['columns'], 'key'));
        $this->assertSame(1, $this->summary($report, 'Selected companies no longer shared'));
        $this->assertStringContainsString('no longer shares its figures', json_encode($report['rows']));

        $this->assertSame($before, [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()], 'nothing is posted');
        $audit = DB::table('audit_logs')->whereIn('company_id', [self::HOME, self::SISTER])->where(fn ($q) => $q->where('document_type', 'group_reporting_grant')->orWhere('document_number', 'like', 'Group reporting%'))->get();
        $this->assertSame(['changed', 'created'], $audit->where('document_type', 'group_reporting_grant')->pluck('action')->unique()->sort()->values()->all());
        $this->assertTrue($audit->contains('document_number', 'Group reporting companies'));
    }

    public function test_company_figures_combined_column_unmapped_accounts_and_rounding(): void
    {
        $this->grant(self::SISTER);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $baseline = $this->report();
        $base = fn ($code, $company) => (float) ($this->row($baseline, $code)['c'.$company] ?? 0);

        // 0.10 + 0.20 on 4100 and 1010 in each company: the combined column is the sum of the rounded figures.
        $this->journal(self::HOME, $this->account(self::HOME, '1010'), $this->account(self::HOME, '4100'), 0.10);
        $this->journal(self::SISTER, $this->account(self::SISTER, '1010'), $this->account(self::SISTER, '4100'), 0.20);
        // An account of the sister company with no matching code in the home chart: not mapped, never added.
        $odd = DB::table('chart_of_accounts')->insertGetId([
            'account_code' => '1987', 'account_name' => 'S10 Unmatched asset', 'account_type_id' => 286, 'normal_balance' => 'debit', 'opening_balance' => 0,
            'current_balance' => 0, 'is_active' => 1, 'is_system_account' => 0, 'creator_id' => self::SISTER, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->journal(self::SISTER, $odd, $this->account(self::SISTER, '4100'), 12.34);

        $report = $this->report();
        $sales = $this->row($report, '4100');
        $this->assertEquals(round($base('4100', self::HOME) - 0.10, 2), $sales['c'.self::HOME]);
        $this->assertEquals(round($base('4100', self::SISTER) - 0.20 - 12.34, 2), $sales['c'.self::SISTER]);
        $this->assertEquals(round($sales['c'.self::HOME] + $sales['c'.self::SISTER], 2), $sales['combined']);
        foreach ($report['rows'] as $row) {
            if (array_key_exists('combined', $row) && $row['combined'] !== null && ($row['code'] ?? null) !== null) {
                $this->assertEquals(round((float) ($row['c'.self::HOME] ?? 0) + (float) ($row['c'.self::SISTER] ?? 0), 2), $row['combined'], 'combined = sum of the shown figures for '.$row['code']);
            }
        }
        $unmapped = collect($report['rows'])->first(fn ($r) => ($r['section'] ?? null) === 'Not mapped' && ($r['code'] ?? null) === '1987');
        $this->assertNotNull($unmapped);
        $this->assertEquals(12.34, $unmapped['c'.self::SISTER]);
        $this->assertNull($unmapped['combined']);
        $this->assertGreaterThanOrEqual(1, $this->summary($report, 'Accounts not mapped'));
        $total = collect($report['rows'])->first(fn ($r) => str_starts_with((string) ($r['account'] ?? ''), 'Balance sheet accounts plus profit and loss to date'));
        $this->assertStringContainsString('mapped accounts only', $total['account']);
        $this->assertEquals(0.0, $total['c'.self::SISTER], 'the sister company still balances, with the unmapped account in its own total');
    }

    public function test_other_currency_company_is_shown_but_not_added(): void
    {
        $this->grant(self::USD);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::USD]])->assertSessionHasNoErrors();
        $this->journal(self::USD, $this->account(self::USD, '1010'), $this->account(self::USD, '4100'), 50);
        $report = $this->report();
        $this->assertSame(1, $this->summary($report, 'Companies not added (other or missing currency)'));
        $this->assertSame(1, $this->summary($report, 'Companies in the combined column'));
        $this->assertSame('Partial', $this->summary($report, 'Combined total'));
        $this->assertStringStartsWith('Partial combined total (QAR)', collect($report['columns'])->firstWhere('key', 'combined')['label']);
        $this->assertSame('Partial combined total: read this first', $report['rows'][0]['section'], 'what is left out comes before any figure');
        $this->assertStringContainsString('NABCO', $report['rows'][1]['account']);
        $this->assertStringStartsWith('PARTIAL COMBINED TOTAL', $report['notes'][0]);
        $this->assertStringContainsString('reports in USD, not QAR', json_encode($report['rows']));
        $label = collect($report['columns'])->firstWhere('key', 'c'.self::USD)['label'];
        $this->assertStringContainsString('(USD)', $label);
        $this->assertSame('number', collect($report['columns'])->firstWhere('key', 'c'.self::USD)['type'], 'no QAR sign on the USD column');
        $this->assertSame('money', collect($report['columns'])->firstWhere('key', 'c'.self::HOME)['type']);
        foreach ($report['rows'] as $row) {
            if (($row['code'] ?? null) !== null && ($row['section'] ?? null) !== 'Not mapped' && array_key_exists('combined', $row)) {
                $this->assertEquals($row['c'.self::HOME] ?? null, $row['combined'], 'the USD figures are not added to the combined column ('.$row['code'].')');
            }
        }
    }

    public function test_complete_and_partial_combined_totals_are_labelled_and_never_called_consolidated(): void
    {
        $this->grant(self::SISTER);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $complete = $this->report();
        $this->assertSame('Complete', $this->summary($complete, 'Combined total'));
        $this->assertSame('Combined total (QAR)', collect($complete['columns'])->firstWhere('key', 'combined')['label']);
        $this->assertNotSame('Partial combined total: read this first', $complete['rows'][0]['section'] ?? null);

        // One unmapped account makes it partial, with the amount shown at the top in its company's column.
        $odd = DB::table('chart_of_accounts')->insertGetId([
            'account_code' => '1987', 'account_name' => 'S10 Unmatched asset', 'account_type_id' => 286, 'normal_balance' => 'debit', 'opening_balance' => 0,
            'current_balance' => 0, 'is_active' => 1, 'is_system_account' => 0, 'creator_id' => self::SISTER, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->journal(self::SISTER, $odd, $this->account(self::SISTER, '4100'), 12.34);
        $partial = $this->report();
        $this->assertSame('Partial', $this->summary($partial, 'Combined total'));
        $this->assertEquals(12.34, $this->summary($partial, 'Net amount not mapped (all companies, own currencies)'));
        $top = collect($partial['rows'])->takeWhile(fn ($r) => ($r['_style'] ?? null) !== 'header' || ($r['section'] ?? '') === 'Partial combined total: read this first');
        $unmappedTop = $top->first(fn ($r) => ($r['section'] ?? null) === 'Not mapped');
        $this->assertNotNull($unmappedTop);
        $this->assertEquals(12.34, $unmappedTop['c'.self::SISTER]);

        foreach (['print', 'excel'] as $kind) {
            $response = $this->get(route('double-entry.reports.finance.'.$kind, ['report' => 'group-report-preview', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']))->assertOk();
            $text = $kind === 'excel'
                ? json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false))
                : json_encode($response->viewData('page')['props']['report']);
            $this->assertStringContainsString('Partial combined total', $text, $kind);
            $this->assertStringContainsString('not mapped, net 12.34', $text, $kind);
            $this->assertStringContainsString('This is not a consolidated statement', $text, $kind);
            $this->assertSame(1, substr_count(strtolower($text), 'consolidated statement'), $kind.': the only mention says it is not one');
        }
    }

    public function test_sharing_needs_the_share_right_and_the_exact_recipient_without_revealing_emails(): void
    {
        $this->login(self::SISTER);
        $this->switchOn(self::SISTER);
        $generic = 'No other active company matches this email and company name.';
        $home = User::findOrFail(self::HOME);
        $client = User::where('type', 'client')->where('created_by', self::SISTER)->first() ?? User::where('type', 'client')->firstOrFail();
        $cases = [
            'unknown email' => ['email' => 'nobody-'.uniqid().'@example.com', 'company_name' => $home->name],
            'right email, wrong name' => ['email' => $home->email, 'company_name' => $home->name.' X'],
            'own company' => $this->recipient(self::SISTER),
            'a person, not a company' => ['email' => $client->email, 'company_name' => $client->name],
        ];
        foreach ($cases as $case => $data) {
            $this->post(route('double-entry.group-reporting.grants.store'), $data)->assertSessionHasErrors(['email' => $generic]);
            $this->assertSame(0, GroupReportingGrant::where('created_by', self::SISTER)->count(), $case);
        }
        DB::table('users')->where('id', self::HOME)->update(['is_disable' => 1]);
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient(self::HOME))->assertSessionHasErrors(['email' => $generic]);
        DB::table('users')->where('id', self::HOME)->update(['is_disable' => 0]);
        // Email and name are compared without case and outer spaces.
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => ' '.strtoupper($home->email), 'company_name' => strtoupper($home->name).' '])->assertSessionHasNoErrors();
        $grant = GroupReportingGrant::where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->firstOrFail();

        // Staff of the sharing company with the group-reporting right but not the share right: no grant, no revoke.
        $id = DB::table('users')->insertGetId([
            'name' => 'Share Staff', 'email' => 's10s-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::SISTER, 'created_by' => self::SISTER, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-group-reporting']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->get(route('double-entry.group-reporting.index'))->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('canShare', false));
        $this->post(route('double-entry.group-reporting.grants.store'), $this->recipient(self::USD))->assertForbidden();
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertForbidden();
        $this->assertNull($grant->fresh()->revoked_at);

        // The grant form is rate limited.
        $this->login(self::SISTER);
        $codes = [];
        for ($i = 0; $i < 11; $i++) {
            $codes[] = $this->post(route('double-entry.group-reporting.grants.store'), ['email' => 'probe'.$i.'@example.com', 'company_name' => 'Probe'])->status();
        }
        $this->assertContains(429, $codes);
    }

    public function test_revoking_removes_the_figures_from_screen_print_excel_and_drill_down(): void
    {
        $this->grant(self::SISTER);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $sisterName = User::findOrFail(self::SISTER)->name;
        $query = ['report' => 'group-report-preview', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31'];
        $excel = fn () => json_encode(\PhpOffice\PhpSpreadsheet\IOFactory::load($this->get(route('double-entry.reports.finance.excel', $query))->assertOk()->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false));
        $this->assertStringContainsString($sisterName.' (QAR)', $excel());

        $this->login(self::SISTER);
        $grant = GroupReportingGrant::where('created_by', self::SISTER)->firstOrFail();
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertRedirect();
        $this->login(self::HOME);
        $this->assertStringNotContainsString($sisterName.' (QAR)', $excel());
        $print = $this->get(route('double-entry.reports.finance.print', $query))->assertOk()->viewData('page')['props']['report'];
        $this->assertNotContains('c'.self::SISTER, array_column($print['columns'], 'key'));
        $this->assertNotContains('c'.self::SISTER, array_column($this->report()['columns'], 'key'));

        // The drill-down never reads another company's ledger, even with its account ids.
        $drill = $this->getJson(route('double-entry.reports.drill', ['kind' => 'ledger', 'accounts' => (string) $this->account(self::SISTER, '4100'), 'to' => '2026-12-31', 'sign' => 1, 'side' => 'net']))->assertOk();
        $this->assertSame([], $drill->json('rows'));
        $this->assertSame(0, $drill->json('count'));
        $this->assertEquals(0, $drill->json('total'));
    }

    public function test_screen_print_and_excel_agree(): void
    {
        $this->grant(self::SISTER);
        $this->login(self::HOME);
        $this->switchOn(self::HOME);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER]])->assertSessionHasNoErrors();
        $this->journal(self::SISTER, $this->account(self::SISTER, '1010'), $this->account(self::SISTER, '4100'), 4321.09);
        $query = ['from_date' => '2026-12-01', 'to_date' => '2026-12-31'];
        $data = $this->report($query);
        $this->get(route('double-entry.reports.finance.print', ['report' => 'group-report-preview'] + $query))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('report.summary', fn ($s) => collect($s)->pluck('value', 'label')->all() == collect($data['summary'])->pluck('value', 'label')->all())
                ->where('report.rows', fn ($rows) => collect($rows)->map(fn ($r) => [$r['code'] ?? null, $r['c'.self::SISTER] ?? null, $r['combined'] ?? null])->all()
                    == collect($data['rows'])->map(fn ($r) => [$r['code'] ?? null, $r['c'.self::SISTER] ?? null, $r['combined'] ?? null])->all()));
        $response = $this->get(route('double-entry.reports.finance.excel', ['report' => 'group-report-preview'] + $query))->assertOk();
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($response->baseResponse->getFile()->getPathname())->getActiveSheet()->toArray(null, false, false);
        $flat = json_encode($sheet);
        $sales = $this->row($data, '4100');
        $excelRow = collect($sheet)->first(fn ($r) => in_array('4100', array_map('strval', $r), true));
        $this->assertNotNull($excelRow);
        $this->assertContains($sales['c'.self::SISTER], array_map(fn ($v) => is_numeric($v) ? round((float) $v, 2) : $v, $excelRow));
        $this->assertContains($sales['combined'], array_map(fn ($v) => is_numeric($v) ? round((float) $v, 2) : $v, $excelRow));
        $this->assertStringContainsString('Nothing is eliminated', $flat);
    }

    public function test_permissions_and_company_isolation(): void
    {
        $this->grant(self::SISTER);
        // A company without a grant cannot select the sister company.
        $this->login(self::STRANGER);
        $this->switchOn(self::STRANGER);
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::SISTER]])->assertSessionHasErrors('companies');
        setSetting(GroupReporting::SELECTION, json_encode([self::SISTER]), self::STRANGER);    // forced into the setting
        Cache::forget('company_settings_'.self::STRANGER);
        $report = $this->report();
        $this->assertNotContains('c'.self::SISTER, array_column($report['columns'], 'key'), 'a forced selection without a grant is never read');
        $this->assertSame(1, $this->summary($report, 'Selected companies no longer shared'));

        // Staff of the home company without the permission: no page, no rows.
        $id = DB::table('users')->insertGetId([
            'name' => 'Group Staff', 'email' => 's10-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff', 'is_enable_login' => 1,
            'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::HOME, 'created_by' => self::HOME, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-double-entry-reports']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->switchOn(self::HOME);
        setSetting(GroupReporting::SELECTION, json_encode([self::HOME, self::SISTER]), self::HOME);
        Cache::forget('company_settings_'.self::HOME);
        $this->login($staff->fresh());
        $this->get(route('double-entry.group-reporting.index'))->assertForbidden();
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => 'x@example.com', 'company_name' => 'X'])->assertForbidden();
        $denied = $this->getJson(route('double-entry.reports.finance.show', ['report' => 'group-report-preview', 'from_date' => '2026-12-01', 'to_date' => '2026-12-31']));
        if ($denied->status() === 200) {
            $this->assertSame([], $denied->json('rows'));
        } else {
            $denied->assertForbidden();
        }
        $staff->givePermissionTo('manage-group-reporting');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->get(route('double-entry.group-reporting.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('companies', fn ($c) => collect($c)->pluck('id')->sort()->values()->all() === [self::SISTER, self::HOME]));
    }
}
