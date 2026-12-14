<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AIAgentService;
use App\Services\AuthSessionService;
use App\Services\CentralAISettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Sithari's review #2: the AI chat greets, answers ERP how-to questions from fixed notes, and uses the company currency. */
class AIAgentChatTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 664;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::findOrFail(self::COMPANY);
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        // A fake provider: no real key is used and nothing leaves the machine.
        $this->app->instance(CentralAISettingsService::class, new class extends CentralAISettingsService {
            public function agentConfig(): ?array
            {
                return ['provider' => 'openai', 'model' => 'test-model', 'api_key' => 'test-key'];
            }
        });
    }

    private function reply(string ...$contents): void
    {
        $sequence = Http::sequence();
        foreach ($contents as $content) {
            $sequence->push(['choices' => [['message' => ['content' => $content]]]]);
        }
        Http::fake(['api.openai.com/*' => $sequence]);
    }

    private function chat(string $message): array
    {
        return app(AIAgentService::class)->chat($message, [], User::findOrFail(self::COMPANY));
    }

    public function test_a_greeting_gets_a_friendly_answer_not_a_refusal(): void
    {
        $this->reply('{"intent":"greeting"}');
        $result = $this->chat('hi');

        $this->assertSame('greeting', $result['intent']);
        $this->assertStringContainsString('Hello', $result['reply']);
        $this->assertStringNotContainsString('I can only answer', $result['reply']);
    }

    public function test_a_how_to_question_is_answered_only_from_the_erp_notes(): void
    {
        $this->reply('{"intent":"how_to"}', 'Yes. Pick the currency on the invoice; rates are in Accounting > System Setup > Currency Rates.');
        $result = $this->chat('can we create invoices in multiple currencies');

        $this->assertSame('how_to', $result['intent']);
        $this->assertStringContainsString('Currency Rates', $result['reply']);

        // The second call carried the fixed notes and the rule not to invent features.
        $prompts = collect(Http::recorded())->map(fn ($pair) => $pair[0]['messages'][0]['content'] ?? '');
        $helpPrompt = $prompts->last();
        $this->assertStringContainsString('Multiple currencies:', $helpPrompt);
        $this->assertStringContainsString('Never say a feature exists unless the notes say so.', $helpPrompt);
    }

    public function test_an_unreadable_planner_reply_is_reported_as_a_failure_not_off_topic(): void
    {
        $this->reply('this is not json');
        $result = $this->chat('show me something');

        $this->assertSame('planner_error', $result['intent']);
        $this->assertStringContainsString('did not catch that', $result['reply']);
    }

    public function test_amount_prompts_use_the_company_currency_not_dollars(): void
    {
        $this->reply('{"intent":"data_query","table":"sales_invoices","aggregate":{"function":"SUM","column":"total_amount"},"filters":{}}', 'Your total is QAR 10.00.');
        $this->chat('total sales');

        $formatPrompt = collect(Http::recorded())->map(fn ($pair) => $pair[0]['messages'][0]['content'] ?? '')->last();
        $symbol = (string) company_setting('currencySymbol', self::COMPANY);
        $this->assertStringContainsString('company currency "'.$symbol.'"', $formatPrompt);
        $this->assertStringNotContainsString('$12,450.50', $formatPrompt);
    }

    public function test_data_questions_stay_inside_the_company(): void
    {
        $this->reply('{"intent":"data_query","table":"sales_invoices","aggregate":{"function":"COUNT","column":"*"},"filters":{}}', 'ok');
        $this->chat('how many invoices');

        $own = \DB::table('sales_invoices')->where('created_by', self::COMPANY)->count();
        $formatPrompt = collect(Http::recorded())->map(fn ($pair) => $pair[0]['messages'][0]['content'] ?? '')->last();
        $this->assertStringContainsString('VALUE: '.$own, $formatPrompt);
    }
}
