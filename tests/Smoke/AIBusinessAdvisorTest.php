<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;
use Workdo\AIBusinessAdvisor\Models\AiBusinessAlert;
use Workdo\AIBusinessAdvisor\Models\AiBusinessHealthScore;
use Workdo\AIBusinessAdvisor\Models\AiBusinessInsight;
use Workdo\AIBusinessAdvisor\Models\AiBusinessRecommendation;
use Workdo\AIBusinessAdvisor\Services\DataAggregationService;

/**
 * AI Business Advisor: only companies with the add-on are analysed, once a day, with
 * their own key; nothing crosses companies. The AI providers are faked (no paid call).
 */
class AIBusinessAdvisorTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    private User $company;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->company = User::findOrFail(self::COMPANY);

        if (!Module_is_active('AIBusinessAdvisor', self::COMPANY) || Module_is_active('AIBusinessAdvisor', self::OTHER_COMPANY)) {
            $this->markTestSkipped('Needs AIBusinessAdvisor active for company 4 and not for 664.');
        }

        AiBusinessHealthScore::where('created_by', self::COMPANY)->whereDate('analysis_date', today())->delete();
        foreach ([self::COMPANY => 'TEST-KEY-COMPANY', self::OTHER_COMPANY => 'TEST-KEY-OTHER'] as $id => $key) {
            $this->configure($id, 'openai', 'gpt-4o', $key);
        }
        $this->forgetAttempts();
        $this->enable('on');
        $this->signIn($this->company);
    }

    protected function tearDown(): void
    {
        // Settings are cached forever: do not leave test values behind after the rollback.
        $this->forgetAttempts();
        parent::tearDown();
    }

    private function forgetAttempts(): void
    {
        Cache::forget('ai-advisor-failed-' . self::COMPANY . '-' . today()->toDateString());
    }

    private function enable(string $value): void
    {
        setSetting('ai_advisor_enabled', $value, User::where('type', 'superadmin')->value('id'), false);
        Cache::forget('admin_settings');
    }

    private function configure(int $companyId, string $provider, string $model, ?string $key): void
    {
        setSetting('ai_agent_provider', $provider, $companyId, false);
        setSetting('ai_agent_model', $model, $companyId, false);
        setSetting('ai_agent_api_key', $key, $companyId, false);
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function answer(): string
    {
        return json_encode([
            'insights' => [
                ['title' => 'Good', 'description' => 'Say "hi" &quot;x&quot;', 'severity' => 'POSITIVE', 'module' => 'account'],
                ['title' => 'Odd values', 'description' => 'text', 'severity' => 'super-bad', 'module' => '<b>x</b>'],
                ['title' => 'No description'],
                'not a row',
            ],
            'recommendations' => [['recommendation' => 'Do it', 'priority' => 'urgent']],
            'alerts' => [['title' => str_repeat('a', 400), 'message' => 'm', 'severity' => 'info']],
        ]);
    }

    private function fakeOpenAi(?string $content = null): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => $content ?? $this->answer()]]]])]);
    }

    private function score(int $companyId): AiBusinessHealthScore
    {
        return AiBusinessHealthScore::create(['score' => 50, 'financial_score' => 50, 'team_score' => 50, 'sales_score' => 50,
            'project_score' => 50, 'operations_score' => 50, 'raw_metrics' => ['secret' => 'RAW-METRIC'],
            'analysis_date' => today(), 'created_by' => $companyId]);
    }

    public function test_refresh_saves_one_analysis_and_cleans_the_answer(): void
    {
        $this->fakeOpenAi();

        $this->post(route('ai-advisor.generate'))->assertSessionHas('success');
        $this->post(route('ai-advisor.generate'))->assertSessionHas('warning');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer TEST-KEY-COMPANY'));

        $score = AiBusinessHealthScore::where('created_by', self::COMPANY)->whereDate('analysis_date', today())->sole();
        $insights = AiBusinessInsight::where('health_score_id', $score->id)->orderBy('id')->get();
        $this->assertSame(['positive', 'info'], $insights->pluck('severity')->all());
        $this->assertSame(['account', 'general'], $insights->pluck('module')->all());
        $this->assertSame('Say "hi" &quot;x&quot;', $insights[0]->description);
        $this->assertSame('medium', AiBusinessRecommendation::where('health_score_id', $score->id)->sole()->priority);
        $this->assertLessThanOrEqual(255, strlen(AiBusinessAlert::where('health_score_id', $score->id)->sole()->title));
    }

    public function test_daily_command_skips_companies_without_the_add_on(): void
    {
        $this->fakeOpenAi();

        $this->artisan('ai-advisor:generate')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer TEST-KEY-OTHER'));
        $this->assertFalse(AiBusinessHealthScore::where('created_by', self::OTHER_COMPANY)->exists());
    }

    public function test_nothing_is_sent_when_switched_off_or_without_a_key(): void
    {
        $this->fakeOpenAi();
        $this->enable('off');
        $this->post(route('ai-advisor.generate'))->assertSessionHas('error');
        $this->artisan('ai-advisor:generate')->assertSuccessful();

        $this->enable('on');
        $this->configure(self::COMPANY, 'openai', 'gpt-4o', null);
        $this->post(route('ai-advisor.generate'))->assertSessionHas('error');

        Http::assertNothingSent();
    }

    public function test_failures_are_reported_and_limited_to_three_a_day(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'bad key']], 401)]);

        for ($i = 0; $i < 5; $i++) {
            $this->post(route('ai-advisor.generate'))->assertSessionHas('error')->assertSessionMissing('success');
        }

        Http::assertSentCount(3);
        $this->assertFalse(AiBusinessHealthScore::where('created_by', self::COMPANY)->whereDate('analysis_date', today())->exists());
    }

    public function test_unusable_answer_is_a_failure(): void
    {
        $this->fakeOpenAi('Sorry, I cannot help.');
        $this->post(route('ai-advisor.generate'))->assertSessionHas('error');

        $this->assertFalse(AiBusinessHealthScore::where('created_by', self::COMPANY)->whereDate('analysis_date', today())->exists());
    }

    public function test_a_running_analysis_is_not_started_twice(): void
    {
        $this->fakeOpenAi();
        $lock = Cache::lock('ai-advisor-run-' . self::COMPANY, 60);
        $lock->get();

        $this->post(route('ai-advisor.generate'))->assertSessionHas('warning');
        $lock->release();

        Http::assertNothingSent();
    }

    public function test_google_anthropic_and_reasoning_models(): void
    {
        $this->configure(self::COMPANY, 'google', 'gemini-2.5-flash', 'TEST-KEY-COMPANY');
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => "```json\n" . $this->answer() . "\n```"]]]]]]),
            'api.anthropic.com/*' => Http::response(['content' => [['type' => 'thinking', 'thinking' => '..'], ['type' => 'text', 'text' => $this->answer()]]]),
            'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => $this->answer()]]]]),
        ]);

        foreach ([['google', 'gemini-2.5-flash'], ['anthropic', 'claude-sonnet-4-5'], ['openai', 'o3']] as [$provider, $model]) {
            $this->configure(self::COMPANY, $provider, $model, 'TEST-KEY-COMPANY');
            AiBusinessHealthScore::where('created_by', self::COMPANY)->whereDate('analysis_date', today())->delete();
            $this->post(route('ai-advisor.generate'))->assertSessionHas('success');
        }

        // The key is never part of a URL.
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'TEST-KEY'));
        Http::assertSent(fn (Request $request) => $request->hasHeader('x-goog-api-key', 'TEST-KEY-COMPANY'));
        Http::assertSent(fn (Request $request) => isset($request['max_completion_tokens']) && !isset($request['temperature']));
    }

    public function test_dashboard_shows_only_this_company_and_no_raw_numbers(): void
    {
        $this->score(self::COMPANY);
        $other = $this->score(self::OTHER_COMPANY);
        AiBusinessAlert::create(['health_score_id' => $other->id, 'title' => 'OTHER-ALERT', 'message' => 'x', 'severity' => 'warning',
            'analysis_date' => today(), 'created_by' => self::OTHER_COMPANY]);

        $response = $this->get(route('ai-advisor.dashboard'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('AIBusinessAdvisor/AIBusinessAdvisor/AIBusinessAdvisor', false)
                ->where('health_score.score', 50)->missing('health_score.raw_metrics')->where('has_today_data', true)->etc());

        $response->assertDontSee('OTHER-ALERT')->assertDontSee('RAW-METRIC')->assertDontSee('TEST-KEY');
        $this->get(route('ai-advisor.dashboard', ['date' => "1' OR 1=1"]))->assertOk();
        $this->get(route('ai-advisor.dashboard') . '?date[]=x')->assertOk();
    }

    public function test_a_company_cannot_change_another_companys_items(): void
    {
        $other = $this->score(self::OTHER_COMPANY);
        $owned = ['health_score_id' => $other->id, 'analysis_date' => today(), 'created_by' => self::OTHER_COMPANY];
        $alert = AiBusinessAlert::create($owned + ['title' => 'x', 'message' => 'x', 'severity' => 'warning']);
        $insight = AiBusinessInsight::create($owned + ['title' => 'x', 'description' => 'x', 'severity' => 'info']);
        $rec = AiBusinessRecommendation::create($owned + ['recommendation' => 'x', 'priority' => 'low']);

        $this->post(route('ai-advisor.alerts.resolve', $alert->id));
        $this->post(route('ai-advisor.insights.dismiss', $insight->id));
        $this->post(route('ai-advisor.recommendations.done', $rec->id));
        $this->post(route('ai-advisor.recommendations.dismiss', $rec->id));

        $this->assertFalse($alert->fresh()->is_resolved);
        $this->assertFalse($insight->fresh()->is_dismissed);
        $this->assertSame('pending', $rec->fresh()->status);
    }

    public function test_staff_without_permission_and_other_companies_are_blocked(): void
    {
        $this->fakeOpenAi();
        $this->score(self::COMPANY);
        $staff = User::forceCreate(['name' => 'No Access Advisor Test', 'email' => 'no-access-advisor-' . uniqid() . '@example.test',
            'password' => bcrypt('x'), 'type' => 'staff', 'created_by' => self::COMPANY, 'is_enable_login' => 1]);

        foreach ([$staff, User::findOrFail(self::OTHER_COMPANY)] as $user) {
            $this->signIn($user);
            $this->get(route('ai-advisor.dashboard'))->assertRedirect();
            $this->post(route('ai-advisor.generate'))->assertRedirect()->assertSessionMissing('success');
        }
        Http::assertNothingSent();
    }

    public function test_only_the_superadmin_changes_the_platform_settings(): void
    {
        $this->company->givePermissionTo('manage-ai-business-advisor-settings');
        $this->post(route('ai-advisor.setting.store'), ['ai_advisor_enabled' => 'off', 'ai_advisor_retention_days' => 5])->assertSessionHas('error');
        $this->assertSame('on', admin_setting('ai_advisor_enabled'));
        $this->assertNull(company_setting('ai_advisor_enabled', self::COMPANY));

        $this->signIn(User::where('type', 'superadmin')->firstOrFail());
        $this->post(route('ai-advisor.setting.store'), ['ai_advisor_enabled' => 'off', 'ai_advisor_retention_days' => 5])->assertSessionHas('success');
        $this->assertSame('off', admin_setting('ai_advisor_enabled'));
        $this->post(route('ai-advisor.setting.store'), ['ai_advisor_enabled' => 'on', 'ai_advisor_retention_days' => 0])->assertSessionHasErrors();
    }

    public function test_income_is_not_counted_twice_and_no_employee_name_is_sent(): void
    {
        $accounts = DB::table('chart_of_accounts')->where('created_by', self::COMPANY)->where('is_active', 1);
        $income = (clone $accounts)->whereBetween('account_code', ['4000', '4999'])->value('id');
        $asset = (clone $accounts)->whereBetween('account_code', ['1000', '1999'])->value('id');
        if (!$income || !$asset) {
            $this->markTestSkipped('Company 4 has no income or asset account.');
        }
        $service = new DataAggregationService();
        $before = $service->getFinancialMetrics(self::COMPANY)['revenue_this_month'];

        // Invoice for 1000 (asset / income), then its payment (asset / asset): income is 1000, not 2000.
        foreach ([['sales_invoice', $income], ['customer_payment', $asset]] as $i => [$type, $creditAccount]) {
            $journal = DB::table('journal_entries')->insertGetId(['journal_number' => 'ADV-TEST-' . $i, 'journal_date' => today(),
                'entry_type' => 'automatic', 'reference_type' => $type, 'description' => 'test', 'total_debit' => 1000, 'total_credit' => 1000,
                'status' => 'posted', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
            foreach ([[$asset, 1000, 0], [$creditAccount, 0, 1000]] as [$account, $debit, $credit]) {
                DB::table('journal_entry_items')->insert(['journal_entry_id' => $journal, 'account_id' => $account, 'debit_amount' => $debit,
                    'credit_amount' => $credit, 'description' => 'test', 'creator_id' => self::COMPANY, 'created_by' => self::COMPANY]);
            }
        }

        $this->assertEqualsWithDelta($before + 1000, $service->getFinancialMetrics(self::COMPANY)['revenue_this_month'], 0.01);
        $this->assertArrayNotHasKey('top_performer_name', $service->getHrmMetrics(self::COMPANY));
    }
}
