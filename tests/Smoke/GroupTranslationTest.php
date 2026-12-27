<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;
use Workdo\DoubleEntry\Models\GroupReportingGrant;
use Workdo\DoubleEntry\Services\GroupReporting;
use Workdo\DoubleEntry\Services\GroupTranslation;

/**
 * Finance phase 2 E2b (PROVISIONAL, Shakir #8 part 1): account maps, the reconciliation check, rates, openings,
 * translation and closes. See docs/plans/finance-phase-2-postings-plan.md sections 15 and 15.10.
 * Nothing here posts a journal or changes any company's books.
 */
class GroupTranslationTest extends TestCase
{
    use DatabaseTransactions;

    private const HOME = 664;      // Brill, QAR
    private const SISTER = 4;      // QAR
    private const USD = 148;       // NABCO, USD

    protected function tearDown(): void
    {
        foreach ([self::HOME, self::SISTER, self::USD] as $company) {
            Cache::forget('company_settings_'.$company);
        }
        parent::tearDown();
    }

    private function login(User|int $user): void
    {
        $user = $user instanceof User ? $user : User::findOrFail($user);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    private function setting(int $company, string $key, string $value): void
    {
        setSetting($key, $value, $company);
        Cache::forget('company_settings_'.$company);
    }

    private function grant(int $grantor, int $grantee = self::HOME): void
    {
        $this->login($grantor);
        $this->setting($grantor, GroupReporting::ENABLED, 'on');
        $u = User::findOrFail($grantee);
        $this->post(route('double-entry.group-reporting.grants.store'), ['email' => $u->email, 'company_name' => $u->name])->assertSessionHasNoErrors();
    }

    /** Sister and USD grant home; home selects both and switches translation on. Ends logged in as home. */
    private function group(bool $translationOn = true): void
    {
        $this->grant(self::SISTER);
        $this->grant(self::USD);
        $this->login(self::HOME);
        $this->setting(self::HOME, GroupReporting::ENABLED, 'on');
        $this->put(route('double-entry.group-reporting.companies'), ['companies' => [self::HOME, self::SISTER, self::USD]])->assertSessionHasNoErrors();
        if ($translationOn) {
            $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => null])->assertSessionHasNoErrors();
        }
    }

    private function account(int $company, string $code): int
    {
        return (int) DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $code)->orderBy('id')->value('id');
    }

    /** A new account in $company copying the type of the account with $likeCode. */
    private function newAccount(int $company, string $code, string $likeCode, array $extra = []): int
    {
        $like = DB::table('chart_of_accounts')->where('created_by', $company)->where('account_code', $likeCode)->first();

        return DB::table('chart_of_accounts')->insertGetId(array_merge([
            'account_code' => $code, 'account_name' => 'E2b '.$code, 'account_type_id' => $like->account_type_id, 'normal_balance' => $like->normal_balance,
            'opening_balance' => 0, 'current_balance' => 0, 'is_active' => 1, 'is_system_account' => 0, 'level' => 1,
            'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ], $extra));
    }

    /** A posted journal of $company: [[account id, debit, credit], ...]. */
    private function journal(int $company, string $date, array $lines, string $referenceType = 'manual'): int
    {
        $id = DB::table('journal_entries')->insertGetId([
            'journal_number' => 'E2B-'.uniqid(), 'journal_date' => $date, 'entry_type' => 'manual', 'reference_type' => $referenceType, 'reference_id' => 0,
            'description' => 'E2b test', 'total_debit' => array_sum(array_column($lines, 1)), 'total_credit' => array_sum(array_column($lines, 2)),
            'status' => 'posted', 'creator_id' => $company, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($lines as [$account, $dr, $cr]) {
            DB::table('journal_entry_items')->insert(['journal_entry_id' => $id, 'account_id' => $account, 'description' => 'E2b test',
                'debit_amount' => $dr, 'credit_amount' => $cr, 'created_by' => $company, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    private function mapping(int $member, string $asOf = '2031-12-31'): array
    {
        return $this->get(route('double-entry.group-reporting.translation.maps', [$member, 'as_of' => $asOf]))->assertOk()->viewData('page')['props']['mapping'];
    }

    private function row(array $mapping, int $accountId): array
    {
        return collect($mapping['rows'])->firstWhere('id', $accountId);
    }

    public function test_switch_and_access(): void
    {
        $this->group(false);
        $this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertSessionHasErrors('enabled');   // key off
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => $this->account(self::HOME, '1010')])
            ->assertSessionHasErrors('cta_account_id');                                                                         // CTA must be equity
        $equity = DB::table('chart_of_accounts as a')->join('account_types as t', 't.id', '=', 'a.account_type_id')->join('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', self::HOME)->where('k.type', 'equity')->value('a.id');
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => $equity])->assertSessionHasNoErrors();
        $this->assertTrue(GroupTranslation::on(self::HOME));
        $this->assertSame((string) $equity, (string) company_setting(GroupTranslation::CTA_ACCOUNT, self::HOME));
        $this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertOk();
        $this->get(route('double-entry.group-reporting.translation.maps', 5928))->assertNotFound();                            // not in the group

        // The server lock closes everything even with the settings left on.
        config(['provisional.finance' => false]);
        $this->assertFalse(GroupTranslation::on(self::HOME));
        $this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertSessionHasErrors('enabled');
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => true, 'cta_account_id' => null])->assertSessionHasErrors('enabled');   // locked: refused before anything is saved
        config(['provisional.finance' => true]);

        // Staff without the group right: refused.
        $id = DB::table('users')->insertGetId(['name' => 'E2b Staff', 'email' => 'e2b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::HOME, 'created_by' => self::HOME, 'created_at' => now(), 'updated_at' => now()]);
        $staff = User::findOrFail($id);
        $staff->givePermissionTo(['manage-double-entry-reports']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->login($staff->fresh());
        $this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertForbidden();
        $this->put(route('double-entry.group-reporting.translation.maps.save', self::SISTER), ['member_account_id' => 1, 'group_account_id' => null])->assertForbidden();

        // Revoke: the member disappears from maps at once.
        $this->login(self::SISTER);
        $grant = GroupReportingGrant::where('created_by', self::SISTER)->where('grantee_company_id', self::HOME)->firstOrFail();
        $this->post(route('double-entry.group-reporting.grants.revoke', $grant))->assertRedirect();
        $this->login(self::HOME);
        $this->get(route('double-entry.group-reporting.translation.maps', self::SISTER))->assertNotFound();
        $this->put(route('double-entry.group-reporting.translation.maps.save', self::SISTER), ['member_account_id' => $this->account(self::SISTER, '1010'), 'group_account_id' => null])->assertNotFound();
    }

    public function test_auto_match_uses_exact_code_strings_and_category(): void
    {
        $this->group();
        $padded = $this->newAccount(self::SISTER, '01010', '1010');        // never matches 1010
        $sub = $this->newAccount(self::SISTER, '1010-01', '1010');
        $homeSub = $this->newAccount(self::HOME, '1010-01', '1010');
        $m = $this->mapping(self::SISTER);
        $this->assertSame('auto', $this->row($m, $this->account(self::SISTER, '1010'))['source']);
        $this->assertSame($this->account(self::HOME, '1010'), $this->row($m, $this->account(self::SISTER, '1010'))['group_account_id']);
        $this->assertSame('unmapped', $this->row($m, $padded)['source']);
        $this->assertSame($homeSub, $this->row($m, $sub)['group_account_id']);

        // A duplicate code in the group chart is never matched automatically.
        $this->newAccount(self::HOME, '1010-01', '1010');
        $m = $this->mapping(self::SISTER);
        $this->assertSame('unmapped', $this->row($m, $sub)['source']);
        $this->assertContains('1010-01', $m['duplicate_codes']);

        // Same code, other category: not matched.
        $odd = $this->newAccount(self::SISTER, '9990', '4100');
        $this->newAccount(self::HOME, '9990', '1010');
        $this->assertSame('unmapped', $this->row($this->mapping(self::SISTER), $odd)['source']);
    }

    public function test_manual_maps_win_and_are_validated(): void
    {
        $this->group();
        $save = fn ($memberAccount, $groupAccount) => $this->put(route('double-entry.group-reporting.translation.maps.save', self::SISTER),
            ['member_account_id' => $memberAccount, 'group_account_id' => $groupAccount]);
        $cash = $this->account(self::SISTER, '1010');
        $save($cash, $this->account(self::HOME, '4100'))->assertSessionHasErrors('group_account_id');             // other category
        $save($cash, $this->account(self::SISTER, '1020'))->assertSessionHasErrors('group_account_id');           // not a home account
        $parent = $this->account(self::HOME, '1020');
        $this->newAccount(self::HOME, '1020-01', '1020', ['parent_account_id' => $parent]);
        $save($cash, $parent)->assertSessionHasErrors('group_account_id');                                        // parent account
        $save($cash, $this->account(self::HOME, '1300'))->assertSessionHasNoErrors();
        $row = $this->row($this->mapping(self::SISTER), $cash);
        $this->assertSame(['manual', $this->account(self::HOME, '1300')], [$row['source'], $row['group_account_id']]);
        $save($cash, null)->assertSessionHasNoErrors();                                                           // clear: back to auto
        $this->assertSame('auto', $this->row($this->mapping(self::SISTER), $cash)['source']);
        $actions = DB::table('audit_logs')->where('company_id', self::HOME)->where('document_type', 'group_account_map')->pluck('action')->unique()->sort()->values()->all();
        $this->assertSame(['created', 'deleted'], $actions);
    }

    public function test_reconciliation_covers_every_balance_and_flags_chart_openings(): void
    {
        $this->group();
        $before = [DB::table('journal_entries')->count(), DB::table('journal_entry_items')->count()];
        $cash = $this->account(self::SISTER, '1010');
        $odd = $this->newAccount(self::SISTER, '9991', '1010', ['is_active' => 0]);   // inactive, no group match
        $this->journal(self::SISTER, '2031-02-01', [[$cash, 500, 0], [$odd, 0, 500]]);
        $m = $this->mapping(self::SISTER);
        $this->assertEquals(-500.0, $this->row($m, $odd)['balance']);
        $this->assertSame('unmapped', $this->row($m, $odd)['source']);
        $this->assertGreaterThanOrEqual(1, $m['unmapped_with_balance']);
        $this->assertEquals(0.0, $m['check']['gap'], 'listed balances agree with the full trial balance');
        $this->assertEquals(0.0, $m['check']['net']);

        // A line on an account outside the member's chart is shown as excluded, never dropped.
        $this->journal(self::SISTER, '2031-02-02', [[$cash, 7, 0], [$this->account(self::HOME, '1020'), 0, 7]]);
        $m = $this->mapping(self::SISTER);
        $this->assertEquals(-7.0, $m['outside']);
        $this->assertEquals(0.0, $m['check']['gap']);

        // A chart opening balance is never added, but it is shown.
        DB::table('chart_of_accounts')->where('id', $cash)->update(['opening_balance' => 250]);
        $m = $this->mapping(self::SISTER);
        $this->assertEquals(250.0, $m['chart_opening']);
        $this->assertEquals(-7.0, $m['outside'], 'opening not added to the journal figures');
        $this->assertSame($before[0] + 2, DB::table('journal_entries')->count(), 'only the test journals exist; translation posts nothing');
    }

    /** Staff of the home company with the group right and, optionally, the approval right. */
    private function staff(bool $approve = true): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'E2b Approver', 'email' => 'e2b-'.uniqid().'@import.local', 'password' => bcrypt(uniqid()), 'type' => 'staff',
            'is_enable_login' => 1, 'email_verified_at' => now(), 'lang' => 'en', 'creator_id' => self::HOME, 'created_by' => self::HOME, 'created_at' => now(), 'updated_at' => now()]);
        $user = User::findOrFail($id);
        $user->givePermissionTo(array_merge(['manage-double-entry-reports', 'manage-group-reporting'], $approve ? ['approve-group-translation'] : []));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $user->fresh();
    }

    private function enterRate(int $member, string $type, string $from, ?string $to, float $rate): \Illuminate\Testing\TestResponse
    {
        return $this->post(route('double-entry.group-reporting.translation.rates.store', $member),
            ['rate_type' => $type, 'date_from' => $from, 'date_to' => $to, 'rate' => $rate, 'source' => 'Test rate source']);
    }

    private function lastRate(int $member): object
    {
        return DB::table('group_translation_rates')->where('created_by', self::HOME)->where('member_company_id', $member)->orderByDesc('id')->first();
    }

    public function test_rates_need_a_second_approver_and_are_versioned(): void
    {
        $this->group();
        $this->enterRate(self::SISTER, 'closing', '2031-12-31', null, 1)->assertSessionHasErrors('rate');           // same currency: no rate needed
        $this->enterRate(self::USD, 'closing', '2031-12-31', null, 0)->assertSessionHasErrors('rate');
        $this->enterRate(self::USD, 'closing', '2031-12-31', null, 3.64)->assertSessionHasNoErrors();
        $draft = $this->lastRate(self::USD);
        $this->assertSame(['draft', 'USD', 'QAR', 1], [$draft->status, $draft->member_currency, $draft->group_currency, (int) $draft->version]);
        $this->enterRate(self::USD, 'closing', '2031-12-31', null, 3.65)->assertSessionHasErrors('rate');           // one draft at a time
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $draft->id]))->assertSessionHasErrors('rate');   // own rate
        $svc = app(GroupTranslation::class);
        $this->assertNull($svc->rate(self::HOME, self::USD, 'closing', '2031-12-01', '2031-12-31'), 'a draft is never used');

        $approver = $this->staff();
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $draft->id]))->assertSessionHasNoErrors();
        $this->assertEquals(3.64, (float) $svc->rate(self::HOME, self::USD, 'closing', '2031-12-01', '2031-12-31')->rate);

        // A correction is a new version; the old one stays until the new one is approved, then it is superseded.
        $this->enterRate(self::USD, 'closing', '2031-12-31', null, 3.66)->assertSessionHasNoErrors();
        $v2 = $this->lastRate(self::USD);
        $this->assertSame([2, (int) $draft->id], [(int) $v2->version, (int) $v2->supersedes_id]);
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $v2->id]))->assertSessionHasErrors('rate');   // entered by the approver
        $this->login(self::HOME);
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $v2->id]))->assertSessionHasNoErrors();
        $this->assertSame('superseded', DB::table('group_translation_rates')->where('id', $draft->id)->value('status'));
        $this->assertEquals(3.66, (float) $svc->rate(self::HOME, self::USD, 'closing', '2031-12-01', '2031-12-31')->rate);
        $this->assertSame(1, DB::table('group_translation_rates')->where('created_by', self::HOME)->where('member_company_id', self::USD)->where('active', true)->count());

        // A user without the approval right cannot approve.
        $this->enterRate(self::USD, 'spot', '2031-03-10', null, 3.6)->assertSessionHasNoErrors();
        $spot = $this->lastRate(self::USD);
        $this->login($this->staff(false));
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $spot->id]))->assertForbidden();
    }

    public function test_average_periods_do_not_overlap_and_spot_lookup_flags_estimates(): void
    {
        $this->group();
        $this->enterRate(self::USD, 'average', '2031-01-01', '2031-03-31', 3.62)->assertSessionHasNoErrors();
        $this->enterRate(self::USD, 'average', '2031-03-01', '2031-04-30', 3.63)->assertSessionHasErrors('date_from');
        $this->enterRate(self::USD, 'average', '2031-04-01', '2031-03-01', 3.63)->assertSessionHasErrors('date_to');
        $this->enterRate(self::USD, 'spot', '2031-03-10', null, 3.61)->assertSessionHasNoErrors();
        $spot = $this->lastRate(self::USD);
        $this->login($this->staff());
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $spot->id]))->assertSessionHasNoErrors();
        $svc = app(GroupTranslation::class);
        $this->assertFalse($svc->spot(self::HOME, self::USD, '2031-03-10')['estimate']);
        $this->assertTrue($svc->spot(self::HOME, self::USD, '2031-03-20')['estimate'], 'an earlier rate in the month is an estimate');
        $this->assertNull($svc->spot(self::HOME, self::USD, '2031-04-02'), 'never taken from another month');
        $this->assertNull($svc->spot(self::HOME, self::USD, '2031-03-05'));
    }

    public function test_opening_translation_needs_every_equity_balance_and_a_second_approver(): void
    {
        $this->group();
        $equity = DB::table('chart_of_accounts as a')->join('account_types as t', 't.id', '=', 'a.account_type_id')->join('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', self::USD)->where('k.type', 'equity')->orderBy('a.account_code')->value('a.id');
        $this->journal(self::USD, '2030-06-30', [[$this->account(self::USD, '1010'), 1000, 0], [$equity, 0, 1000]]);
        $store = fn (array $lines, $cta = 0) => $this->post(route('double-entry.group-reporting.translation.openings.store', self::USD),
            ['start_date' => '2031-01-01', 'opening_cta' => $cta, 'source' => 'Audited 2030 accounts', 'lines' => $lines]);
        $this->get(route('double-entry.group-reporting.translation.setup', [self::USD, 'start' => '2031-01-01']))->assertOk();
        $own = collect(app(GroupTranslation::class)->openingEquity(self::USD, '2031-01-01'))->firstWhere('id', $equity)['own'];
        $store([])->assertSessionHasErrors('lines');                                                                     // equity with a balance needs an amount
        $store([$this->account(self::USD, '1010') => 5])->assertSessionHasErrors('lines');                             // not equity
        $this->post(route('double-entry.group-reporting.translation.openings.store', self::USD),
            ['start_date' => '2031-01-01', 'source' => 'x source', 'lines' => [$equity => -3600]])->assertSessionHasErrors('opening_cta');   // CTA has no default
        $lines = [];
        foreach (app(GroupTranslation::class)->openingEquity(self::USD, '2031-01-01') as $e) {
            if (abs($e['own']) >= 0.01) {
                $lines[$e['id']] = round($e['own'] * 3.6, 2);
            }
        }
        $store($lines, 12.5)->assertSessionHasNoErrors();
        $opening = DB::table('group_translation_openings')->where('created_by', self::HOME)->where('member_company_id', self::USD)->orderByDesc('id')->first();
        $this->assertEquals($own, (float) DB::table('group_translation_opening_lines')->where('opening_id', $opening->id)->where('member_account_id', $equity)->value('own_amount'));
        $this->post(route('double-entry.group-reporting.translation.openings.approve', [self::USD, $opening->id]))->assertSessionHasErrors('opening');   // own entry

        // A journal before the start date posted after entry: approval refused.
        $this->journal(self::USD, '2030-12-15', [[$this->account(self::USD, '1010'), 10, 0], [$equity, 0, 10]]);
        $this->login($this->staff());
        $this->post(route('double-entry.group-reporting.translation.openings.approve', [self::USD, $opening->id]))->assertSessionHasErrors('opening');
    }

    // ------------------------------------------------------------------ E2b-3: translation, closes, report

    private function equityAccount(int $company, int $skip = 0): int
    {
        return (int) DB::table('chart_of_accounts as a')->join('account_types as t', 't.id', '=', 'a.account_type_id')->join('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', $company)->where('k.type', 'equity')->whereNotIn('a.id', DB::table('chart_of_accounts')->whereNotNull('parent_account_id')->select('parent_account_id'))
            ->orderBy('a.account_code')->skip($skip)->value('a.id');
    }

    private function revenueAccount(int $company): int
    {
        return (int) DB::table('chart_of_accounts as a')->join('account_types as t', 't.id', '=', 'a.account_type_id')->join('account_categories as k', 'k.id', '=', 't.category_id')
            ->where('a.created_by', $company)->where('k.type', 'revenue')->orderBy('a.account_code')->value('a.id');
    }

    /** Map every unmapped USD account to a home account of the same category, so the member can be complete. */
    private function mapAll(): void
    {
        $t = app(GroupTranslation::class);
        $home = $t->accounts(self::HOME);
        $usd = $t->accounts(self::USD);
        foreach ($t->resolve(self::HOME, self::USD) as $id => $r) {
            if ($r['source'] === 'unmapped') {
                $target = collect($home)->first(fn ($h) => $h['category'] === $usd[$id]['category'] && !$h['parent']);
                $this->put(route('double-entry.group-reporting.translation.maps.save', self::USD), ['member_account_id' => $id, 'group_account_id' => $target['id']])->assertSessionHasNoErrors();
            }
        }
    }

    /** Home enters, staff approves. */
    private function approvedRate(User $approver, string $type, string $from, ?string $to, float $rate): void
    {
        $this->login(self::HOME);
        $this->enterRate(self::USD, $type, $from, $to, $rate)->assertSessionHasNoErrors();
        $id = $this->lastRate(self::USD)->id;
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.translation.rates.approve', [self::USD, $id]))->assertSessionHasNoErrors();
    }

    /** USD member ready for January 2031: maps, an approved opening at $opening and approved closing/average rates. Ends logged in as home. */
    private function readyUsd(float $opening, float $closing, float $average, float $openingCta = 0.0): User
    {
        $this->group();
        $this->mapAll();
        $approver = $this->staff();
        $lines = [];
        foreach (app(GroupTranslation::class)->openingEquity(self::USD, '2031-01-01') as $e) {
            if (abs($e['own']) >= 0.01) {
                $lines[$e['id']] = round($e['own'] * $opening, 2);
            }
        }
        $this->post(route('double-entry.group-reporting.translation.openings.store', self::USD),
            ['start_date' => '2031-01-01', 'opening_cta' => $openingCta, 'source' => 'Audited 2030 accounts', 'lines' => $lines])->assertSessionHasNoErrors();
        $id = DB::table('group_translation_openings')->where('created_by', self::HOME)->where('member_company_id', self::USD)->orderByDesc('id')->value('id');
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.translation.openings.approve', [self::USD, $id]))->assertSessionHasNoErrors();
        $this->approvedRate($approver, 'closing', '2031-01-31', null, $closing);
        $this->approvedRate($approver, 'average', '2031-01-01', '2031-01-31', $average);
        $this->login(self::HOME);

        return $approver;
    }

    private function translate(string $from = '2031-01-01', string $to = '2031-01-31', int $member = self::USD): array
    {
        return app(GroupTranslation::class)->translate(self::HOME, $member, $from, $to);
    }

    public function test_uniform_rate_gives_no_translation_adjustment(): void
    {
        $journals = DB::table('journal_entries')->count();
        $this->readyUsd(3.64, 3.64, 3.64);
        $this->journal(self::USD, '2031-01-10', [[$this->account(self::USD, '1010'), 100, 0], [$this->revenueAccount(self::USD), 0, 100]]);
        $t = $this->translate();
        $this->assertTrue($t['complete'], implode(' | ', $t['reasons']));
        // One rate for everything: the translated trial balance still balances, so the adjustment is only opening rounding.
        $this->assertLessThan(1.0, abs($t['closing_cta']));
        $this->assertEquals(0.0, round($t['translated_total'] + $t['closing_cta'] + $t['rounding'], 2));
        $this->assertEquals(0.0, $t['opening_cta']);
        $this->assertEquals(round($t['closing_cta'] - $t['opening_cta'], 2), $t['cta_movement']);
        $this->assertEquals(-364.0, collect($t['rows'])->firstWhere('account_id', $this->revenueAccount(self::USD))['group']);
        $this->assertSame($journals + 1, DB::table('journal_entries')->count(), 'Translation must not post anything.');
    }

    public function test_different_rates_produce_the_adjustment_and_rounding_line(): void
    {
        $this->readyUsd(3.60, 3.70, 3.65);
        $cash = $this->account(self::USD, '1010');
        $this->journal(self::USD, '2031-01-10', [[$cash, 100.01, 0], [$this->revenueAccount(self::USD), 0, 100.01]]);
        $t = $this->translate();
        $this->assertTrue($t['complete'], implode(' | ', $t['reasons']));
        // Hand check: every own line is translated, then CTA = -(unrounded total), rounding absorbs the cents.
        $rows = collect($t['rows']);
        $this->assertEquals(round(-100.01 * 3.65, 2), $rows->firstWhere('account_id', $this->revenueAccount(self::USD))['group']);
        $this->assertEquals('closing', $rows->firstWhere('account_id', $cash)['rate_type']);
        $this->assertNotEquals(0.0, $t['closing_cta']);
        $this->assertEquals(0.0, round($rows->sum(fn ($r) => (float) $r['group']) + $t['closing_cta'] + $t['rounding'], 2));
        $this->assertLessThan(0.05, abs($t['rounding']));
    }

    public function test_a_partial_member_has_no_adjustment(): void
    {
        $this->group();
        $t = $this->translate();
        $this->assertFalse($t['complete']);
        $this->assertNull($t['closing_cta']);
        $this->assertNull($t['rounding']);
        $text = implode(' ', $t['reasons']);
        $this->assertStringContainsString('closing rate', $text);
        $this->assertStringContainsString('average rate', $text);
        $this->assertStringContainsString('No opening', $text);

        // A same-currency member needs no rate and no translated opening.
        $sister = $this->translate('2031-01-01', '2031-01-31', self::SISTER);
        $this->assertTrue($sister['same_currency']);
        $this->assertSame(1.0, $sister['closing_rate']);
        $this->assertStringNotContainsString('rate', implode(' ', $sister['reasons']));
        $this->assertStringNotContainsString('No opening', implode(' ', $sister['reasons']));
    }

    public function test_equity_movements_use_the_spot_rate_and_flag_estimates(): void
    {
        $approver = $this->readyUsd(3.60, 3.70, 3.65);
        $capital = $this->equityAccount(self::USD);
        $this->journal(self::USD, '2031-01-20', [[$this->account(self::USD, '1010'), 50, 0], [$capital, 0, 50]]);
        $t = $this->translate();
        $this->assertFalse($t['complete']);
        $this->assertStringContainsString('No spot rate for 2031-01-20', collect($t['rows'])->firstWhere('account_id', $capital)['note']);

        $this->approvedRate($approver, 'spot', '2031-01-05', null, 3.62);
        $this->login(self::HOME);
        $t = $this->translate();
        $this->assertTrue($t['complete'], implode(' | ', $t['reasons']));
        $row = collect($t['rows'])->firstWhere('account_id', $capital);
        $this->assertStringContainsString('estimate (rate of 2031-01-05)', $row['note']);
        $openingGroup = (float) DB::table('group_translation_opening_lines')->where('member_account_id', $capital)->orderByDesc('id')->value('group_amount');
        $this->assertEquals(round($openingGroup - 50 * 3.62, 2), $row['group']);
    }

    public function test_close_needs_a_second_user_and_carries_forward(): void
    {
        $approver = $this->readyUsd(3.60, 3.70, 3.65, 0.0);
        $this->journal(self::USD, '2031-01-10', [[$this->account(self::USD, '1010'), 100, 0], [$this->revenueAccount(self::USD), 0, 100]]);
        $prepare = fn (string $from, string $to) => $this->post(route('double-entry.group-reporting.translation.closes.store', self::USD), ['period_from' => $from, 'period_to' => $to]);
        $prepare('2031-01-01', '2031-01-31')->assertSessionHasNoErrors();
        $prepare('2031-01-01', '2031-01-31')->assertSessionHasErrors('close');                       // one draft per period
        $close = DB::table('group_translation_closes')->where('created_by', self::HOME)->where('member_company_id', self::USD)->orderByDesc('id')->first();
        $this->assertSame('draft', $close->status);
        $this->post(route('double-entry.group-reporting.translation.closes.approve', [self::USD, $close->id]))->assertSessionHasErrors('close');   // own entry
        $this->login($this->staff(false));
        $this->post(route('double-entry.group-reporting.translation.closes.approve', [self::USD, $close->id]))->assertForbidden();                 // no approval right
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.translation.closes.approve', [self::USD, $close->id]))->assertSessionHasNoErrors();
        $jan = DB::table('group_translation_closes')->where('id', $close->id)->first();
        $this->assertSame('approved', $jan->status);
        $this->assertNotEquals(0.0, (float) $jan->closing_cta);

        // February starts from January's close: its opening CTA is January's closing CTA (non-zero).
        $this->approvedRate($approver, 'closing', '2031-02-28', null, 3.75);
        $this->approvedRate($approver, 'average', '2031-02-01', '2031-02-28', 3.72);
        $this->login(self::HOME);
        $feb = $this->translate('2031-02-01', '2031-02-28');
        $this->assertTrue($feb['complete'], implode(' | ', $feb['reasons']));
        $this->assertEquals((float) $jan->closing_cta, $feb['opening_cta']);
        $this->assertEquals(round($feb['closing_cta'] - $feb['opening_cta'], 2), $feb['cta_movement']);
        $this->assertSame(['type' => 'close', 'id' => (int) $jan->id], $feb['sources']['base']);

        // A skipped period has no opening.
        $mar = $this->translate('2031-04-01', '2031-04-30');
        $this->assertStringContainsString('No opening', implode(' ', $mar['reasons']));
        $this->assertSame([], app(GroupTranslation::class)->staleReasons(self::HOME, $jan));
    }

    public function test_a_close_goes_stale_when_its_sources_change(): void
    {
        $approver = $this->readyUsd(3.60, 3.70, 3.65);
        $this->post(route('double-entry.group-reporting.translation.closes.store', self::USD), ['period_from' => '2031-01-01', 'period_to' => '2031-01-31'])->assertSessionHasNoErrors();
        $id = DB::table('group_translation_closes')->where('created_by', self::HOME)->where('member_company_id', self::USD)->orderByDesc('id')->value('id');
        $this->login($approver);
        $this->post(route('double-entry.group-reporting.translation.closes.approve', [self::USD, $id]))->assertSessionHasNoErrors();
        $this->login(self::HOME);
        $stale = fn () => app(GroupTranslation::class)->staleReasons(self::HOME, DB::table('group_translation_closes')->where('id', $id)->first());
        $this->assertSame([], $stale());

        // 1. A back-dated journal inside the closed period.
        $journal = $this->journal(self::USD, '2031-01-15', [[$this->account(self::USD, '1010'), 7, 0], [$this->revenueAccount(self::USD), 0, 7]]);
        $this->assertStringContainsString('Journals of this company', implode(' ', $stale()));
        $this->approvedRate($approver, 'closing', '2031-02-28', null, 3.75);
        $this->approvedRate($approver, 'average', '2031-02-01', '2031-02-28', 3.72);
        $this->login(self::HOME);
        $this->assertStringContainsString('stale', implode(' ', $this->translate('2031-02-01', '2031-02-28')['reasons']));
        $this->post(route('double-entry.group-reporting.translation.closes.store', self::USD), ['period_from' => '2031-02-01', 'period_to' => '2031-02-28'])->assertSessionHasErrors('close');
        DB::table('journal_entry_items')->where('journal_entry_id', $journal)->delete();
        DB::table('journal_entries')->where('id', $journal)->delete();
        $this->assertSame([], $stale());

        // 2. A map change.
        $revenue = $this->revenueAccount(self::USD);
        $other = collect(app(GroupTranslation::class)->accounts(self::HOME))->filter(fn ($a) => $a['category'] === 'revenue' && !$a['parent'])
            ->first(fn ($a) => $a['id'] !== app(GroupTranslation::class)->resolve(self::HOME, self::USD)[$revenue]['group_account_id']);
        $this->put(route('double-entry.group-reporting.translation.maps.save', self::USD), ['member_account_id' => $revenue, 'group_account_id' => $other['id']])->assertSessionHasNoErrors();
        $this->assertStringContainsString('account map', implode(' ', $stale()));

        // 3. A superseded rate.
        $this->approvedRate($approver, 'closing', '2031-01-31', null, 3.71);
        $this->login(self::HOME);
        $this->assertStringContainsString('superseded', implode(' ', $stale()));
    }

    public function test_year_end_close_moves_translated_profit_to_retained_earnings(): void
    {
        $this->readyUsd(3.60, 3.70, 3.65);
        $revenue = $this->revenueAccount(self::USD);
        $retained = $this->equityAccount(self::USD);
        $this->journal(self::USD, '2031-01-10', [[$this->account(self::USD, '1010'), 100, 0], [$revenue, 0, 100]]);
        // Clear every income and expense balance into retained earnings, as the year-end close does.
        $t = app(GroupTranslation::class);
        $accounts = $t->accounts(self::USD);
        $lines = [];
        $total = 0.0;
        foreach ($t->balances(self::USD, '2031-01-31') as $id => $bal) {
            if (in_array($accounts[$id]['category'] ?? null, ['revenue', 'expenses'], true) && abs($bal) >= 0.005) {
                $lines[] = [$id, $bal < 0 ? -$bal : 0, $bal > 0 ? $bal : 0];
                $total += $bal;
            }
        }
        $lines[] = [$retained, $total < 0 ? 0 : $total, $total < 0 ? -$total : 0];
        $this->journal(self::USD, '2031-01-31', $lines, 'year_end_close');

        $r = $this->translate();
        $this->assertTrue($r['complete'], implode(' | ', $r['reasons']));
        $bridge = collect($r['rows'])->firstWhere('category', 'bridge');
        $this->assertNotNull($bridge);
        $unclosed = collect($r['rows'])->first(fn ($row) => $row['account_id'] === GroupTranslation::UNCLOSED);
        // The bridge clears the translated profit: earlier unclosed profit plus this period's profit.
        $this->assertEquals(round(-((float) ($unclosed['group'] ?? 0) + $r['profit_group']), 2), $bridge['group']);
        $this->assertEquals(0.0, $r['carry']['unclosed_group']);
        // Income and expense rows are this period's movement only, not the clearing lines.
        $this->assertEquals(round(-100 * 3.65, 2), collect($r['rows'])->firstWhere('account_id', $revenue)['group']);

        // A year-end close that does not move all of the profit is flagged.
        $this->journal(self::USD, '2031-01-31', [[$retained, 1, 0], [$this->account(self::USD, '1010'), 0, 1]], 'year_end_close');
        $this->assertStringContainsString('year-end close moved', implode(' ', $this->translate()['reasons']));
    }

    public function test_translated_trial_balance_report_respects_switch_and_revoke(): void
    {
        $this->readyUsd(3.60, 3.70, 3.65);
        $query = ['report' => 'translated-trial-balance', 'from_date' => '2031-01-01', 'to_date' => '2031-01-31'];
        $json = $this->getJson(route('double-entry.reports.finance.show', $query))->assertOk()->json();
        $text = json_encode($json['rows']);
        $this->assertStringContainsString('USD to QAR', $text);
        $this->assertStringContainsString('Translation adjustment (CTA) at the end', $text);
        $this->get(route('double-entry.reports.finance.print', $query))->assertOk()->assertSee('Translated Trial Balance');
        $this->get(route('double-entry.reports.finance.excel', $query))->assertOk();

        // The USD company revokes its grant: its figures disappear from the report.
        $this->login(self::USD);
        GroupReportingGrant::where('created_by', self::USD)->where('grantee_company_id', self::HOME)->whereNull('revoked_at')->get()
            ->each(fn ($g) => $this->post(route('double-entry.group-reporting.grants.revoke', $g->id))->assertRedirect());
        $this->login(self::HOME);
        $after = json_encode($this->getJson(route('double-entry.reports.finance.show', $query))->assertOk()->json('rows'));
        $this->assertStringNotContainsString('USD to QAR', $after);
        $this->get(route('double-entry.group-reporting.translation.setup', self::USD))->assertNotFound();

        // Switched off: no figures.
        $this->put(route('double-entry.group-reporting.translation.settings'), ['enabled' => false, 'cta_account_id' => null])->assertSessionHasNoErrors();
        $off = $this->getJson(route('double-entry.reports.finance.show', $query))->assertOk()->json();
        $this->assertSame([], $off['rows']);
    }
}
