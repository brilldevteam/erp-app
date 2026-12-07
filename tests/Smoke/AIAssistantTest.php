<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * AI Assistant 5.2: each company uses only its own key, the browser cannot raise
 * the number or size of paid AI answers, and the settings keep the stored key.
 * The AI providers are faked: no real (paid) call is made.
 */
class AIAssistantTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 4;
    private const OTHER_COMPANY = 664;

    private User $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = User::findOrFail(self::COMPANY);
        $this->signIn($this->company);

        if (!function_exists('Module_is_active') || !Module_is_active('AIAssistant', self::COMPANY)) {
            $this->markTestSkipped('AIAssistant is not active for the test company.');
        }

        $this->configure(self::COMPANY, 'openai', 'gpt-4', 'TEST-KEY-COMPANY');
        $this->configure(self::OTHER_COMPANY, 'openai', 'gpt-4', 'TEST-KEY-OTHER');
    }

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function configure(int $companyId, string $provider, string $model, ?string $key): void
    {
        setSetting('ai_provider', $provider, $companyId, false);
        setSetting('ai_model', $model, $companyId, false);
        setSetting('ai_api_key', $key, $companyId, false);
    }

    private function generate(array $settings)
    {
        return $this->postJson(route('ai-assistant.generate'), [
            'fieldType' => 'description',
            'settings' => $settings + ['language' => 'english', 'creativity' => 'medium', 'fieldContent' => ''],
            'context' => ['module' => 'taskly', 'submodule' => 'project'],
        ]);
    }

    private function fakeOpenAi(int $answers = 5): void
    {
        Http::fake(['api.openai.com/*' => Http::response([
            'choices' => array_map(fn ($i) => ['message' => ['content' => "Answer {$i}"]], range(1, $answers)),
        ])]);
    }

    public function test_model_list_has_no_glued_names_and_no_key(): void
    {
        $response = $this->getJson(route('ai-assistant.settings.index'))->assertOk();

        foreach ($response->json('providers') as $provider) {
            foreach ($provider['models'] as $model) {
                $this->assertStringNotContainsString(',', $model);
            }
        }
        $this->assertStringNotContainsString('TEST-KEY', $response->getContent());
    }

    public function test_generate_uses_this_companys_key_and_returns_results(): void
    {
        $this->fakeOpenAi(1);

        $this->generate(['resultCount' => 1, 'maxLength' => 100])
            ->assertOk()->assertJson(['success' => true, 'results' => ['Answer 1']]);

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer TEST-KEY-COMPANY'));
        Http::assertNotSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer TEST-KEY-OTHER'));
    }

    public function test_browser_cannot_raise_result_count_or_length(): void
    {
        $this->fakeOpenAi();

        $this->generate(['resultCount' => 1000, 'maxLength' => 999999])->assertOk();

        Http::assertSent(fn (Request $request) => $request['n'] === 5 && $request['max_tokens'] === 500);
    }

    public function test_missing_settings_do_not_crash(): void
    {
        $this->fakeOpenAi(1);

        $this->postJson(route('ai-assistant.generate'), ['fieldType' => 'description'])->assertOk()->assertJson(['success' => true]);

        Http::assertSent(fn (Request $request) => $request['n'] === 1 && $request['max_tokens'] === 100 && $request['temperature'] === 0.7);
    }

    public function test_openai_reasoning_models_get_the_right_fields(): void
    {
        $this->configure(self::COMPANY, 'openai', 'o3', 'TEST-KEY-COMPANY');
        $this->fakeOpenAi(1);

        $this->generate(['resultCount' => 1, 'maxLength' => 100])->assertOk();

        Http::assertSent(fn (Request $request) => isset($request['max_completion_tokens'])
            && !isset($request['max_tokens']) && !isset($request['temperature']));
    }

    public function test_anthropic_makes_at_most_five_calls(): void
    {
        $this->configure(self::COMPANY, 'anthropic', 'claude-sonnet-4-5', 'TEST-KEY-COMPANY');
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['text' => 'Claude answer']]])]);

        $this->generate(['resultCount' => 50, 'maxLength' => 100])->assertOk()->assertJsonCount(5, 'results');

        Http::assertSentCount(5);
        Http::assertSent(fn (Request $request) => $request->hasHeader('x-api-key', 'TEST-KEY-COMPANY'));
    }

    public function test_google_returns_one_result_per_call(): void
    {
        $this->configure(self::COMPANY, 'google', 'gemini-2.5-flash', 'TEST-KEY-COMPANY');
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'Gemini answer']]]]],
        ])]);

        $this->generate(['resultCount' => 2, 'maxLength' => 100])->assertOk()->assertJsonCount(2, 'results');

        Http::assertSentCount(2);
    }

    public function test_company_without_a_key_gets_a_clear_error_and_never_uses_another_companys_key(): void
    {
        $this->configure(self::COMPANY, 'openai', 'gpt-4', null);
        $this->fakeOpenAi(1);

        $this->generate(['resultCount' => 1, 'maxLength' => 100])->assertStatus(422)->assertJson(['success' => false]);

        Http::assertNothingSent();
    }

    public function test_form_with_a_list_of_rows_does_not_crash(): void
    {
        $this->fakeOpenAi(1);

        $this->postJson(route('ai-assistant.generate'), [
            'fieldType' => 'description',
            'context' => ['name' => 'Order', 'tags' => ['a', 'b'], 'items' => [
                ['product_id' => 987654, 'title' => 'Chair', 'quantity' => 2, 'taxes' => [['rate' => 5]]],
                ['product_id' => 987655, 'title' => 'Desk', 'quantity' => 1, 'taxes' => []],
            ]],
        ])->assertOk()->assertJson(['success' => true]);

        Http::assertSent(function (Request $request) {
            $prompt = $request['messages'][0]['content'];

            return str_contains($prompt, 'tags: a, b')
                && str_contains($prompt, 'items: (title: Chair, quantity: 2, taxes: (rate: 5)), (title: Desk, quantity: 1)')
                && !str_contains($prompt, '987654');
        });

        $this->postJson(route('ai-assistant.generate'), ['fieldType' => 'description', 'context' => 'text'])->assertOk();
    }

    public function test_provider_error_is_shown_not_a_crash(): void
    {
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Invalid API key']], 401)]);

        $this->generate(['resultCount' => 1, 'maxLength' => 100])->assertStatus(422)->assertJson(['success' => false, 'show_toast' => true]);
    }

    public function test_saving_settings_without_a_new_key_keeps_the_stored_key(): void
    {
        if (!$this->company->can('edit-ai-assistant-settings')) {
            $this->markTestSkipped('Test company lacks edit-ai-assistant-settings.');
        }

        $this->post(route('ai-assistant.settings.store'), ['settings' => ['ai_provider' => 'openai', 'ai_model' => 'gpt-4o', 'ai_api_key' => '']])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('gpt-4o', company_setting('ai_model', self::COMPANY));
        $this->assertSame('TEST-KEY-COMPANY', company_setting('ai_api_key', self::COMPANY));
        $this->assertSame('TEST-KEY-OTHER', company_setting('ai_api_key', self::OTHER_COMPANY));
    }

    public function test_settings_reject_unknown_keys_and_staff_without_permission(): void
    {
        $this->post(route('ai-assistant.settings.store'), ['settings' => ['ai_provider' => 'openai', 'ai_model' => 'gpt-4', 'company_name' => 'x']])
            ->assertSessionHasErrors('settings');

        $staff = User::forceCreate(['name' => 'No Access AI Test', 'email' => 'no-access-ai-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => self::COMPANY, 'is_enable_login' => 1]);
        $this->signIn($staff);

        $this->post(route('ai-assistant.settings.store'), ['settings' => ['ai_provider' => 'openai', 'ai_model' => 'gpt-3.5-turbo', 'ai_api_key' => 'STOLEN']])
            ->assertRedirect();
        $this->assertSame('TEST-KEY-COMPANY', company_setting('ai_api_key', self::COMPANY));
    }
}
