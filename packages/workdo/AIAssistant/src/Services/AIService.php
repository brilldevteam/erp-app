<?php

namespace Workdo\AIAssistant\Services;

use App\Services\CentralAISettingsService;
use Illuminate\Support\Facades\Http;

class AIService
{
    public function generateContent($fieldType, $settings, $context = [])
    {
        $config = app(CentralAISettingsService::class)->assistantConfig();

        if (!$config) {
            throw new \Exception(__('AI configuration not found'));
        }

        // Each result is a separate paid API call for some providers: keep the count between 1 and 5.
        $settings = is_array($settings) ? $settings : [];
        $settings['resultCount'] = min(max((int) ($settings['resultCount'] ?? 1), 1), 5);
        // Same range as the length slider (50-500 characters); also stops oversized paid answers.
        $settings['maxLength'] = min(max((int) ($settings['maxLength'] ?? 100), 50), 500);
        $settings['creativity'] = in_array($settings['creativity'] ?? null, ['low', 'medium', 'high'], true) ? $settings['creativity'] : 'medium';

        $promptBuilder = new PromptBuilder();
        $prompt        = $promptBuilder->buildPrompt($fieldType, $settings, $context);

        return $this->callAI($config['provider'], $config['model'], $config['api_key'], $prompt, $settings);
    }

    private function callAI($provider, $model, $apiKey, $prompt, $settings)
    {
        switch ($provider) {
            case 'openai':
                return $this->callOpenAI($model, $apiKey, $prompt, $settings);
            case 'anthropic':
                return $this->callAnthropic($model, $apiKey, $prompt, $settings);
            case 'google':
                return $this->callGoogle($model, $apiKey, $prompt, $settings);
            default:
                throw new \Exception(__('Unsupported AI provider'));
        }
    }

    private function callOpenAI($model, $apiKey, $prompt, $settings)
    {
        $payload = [
            'model'       => $model,
            'messages'    => [
                ['role' => 'user', 'content' => $prompt]
            ],
            'n'           => $settings['resultCount']
        ];

        // OpenAI reasoning models (o1, o3, o4-mini...) reject max_tokens and temperature.
        if (preg_match('/^o\d/', (string) $model)) {
            $payload['max_completion_tokens'] = max(2000, (int) $settings['maxLength']);
        } else {
            $payload['max_tokens'] = $settings['maxLength'];
            $payload['temperature'] = $this->getTemperature($settings['creativity']);
        }

        $response = Http::withHeaders([
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type'  => 'application/json',
        ])->post('https://api.openai.com/v1/chat/completions', $payload);

        if ($response->successful()) {
            $data = $response->json();
            return collect($data['choices'])->pluck('message.content')->toArray();
        }

        throw new \Exception('OpenAI API error: ' . $response->body());
    }

    private function callAnthropic($model, $apiKey, $prompt, $settings)
    {
        $results = [];
        
        for ($i = 0; $i < $settings['resultCount']; $i++) {
        $response = Http::withHeaders([
            'x-api-key'         => $apiKey,
            'Content-Type'      => 'application/json',
            'anthropic-version' => '2023-06-01'
        ])->post('https://api.anthropic.com/v1/messages', [
            'model'       => $model,
            'max_tokens'  => $settings['maxLength'],
            'temperature' => $this->getTemperature($settings['creativity']),
            'messages'    => [
                ['role' => 'user', 'content' => $prompt]
            ]
        ]);

        if ($response->successful()) {
            $data    = $response->json();
                if (isset($data['content'][0]['text'])) {
                $results[] = $data['content'][0]['text'] ?? '';
            }
            } else {
                throw new \Exception(__('Anthropic API error: ') . $response->body());
            }
        }

        return $results;
    }

    private function callGoogle($model, $apiKey, $prompt, $settings)
    {
        $results = [];
        
        for ($i = 0; $i < $settings['resultCount']; $i++) {
        $response = Http::withHeaders([
            'Content-Type' => 'application/json',
        ])->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
            'contents'         => [
                [
                    'parts' => [
                        ['text' => $prompt]
                    ]
                ]
            ],
            'generationConfig' => [
                'temperature'     => $this->getTemperature($settings['creativity']),
                'maxOutputTokens' => max(2000, intval($settings['maxLength']))
            ]
        ]);

        if ($response->successful()) {
            $data = $response->json();

            // Check for API errors in response
            if (isset($data['error'])) {
                throw new \Exception(__('Google API error: ') . $data['error']['message']);
            }

            if (isset($data['candidates']) && !empty($data['candidates'])) {
                    $candidate = $data['candidates'][0];
                    // Check if content was blocked
                    if (isset($candidate['finishReason']) && $candidate['finishReason'] === 'SAFETY') {
                        throw new \Exception(__('Content was blocked by safety filters'));
                    }

                    // Handle different response structures
                    $text = '';
                    if (isset($candidate['content']['parts'][0]['text'])) {
                        $text = trim($candidate['content']['parts'][0]['text']);
                    } elseif (isset($candidate['finishReason']) && $candidate['finishReason'] === 'MAX_TOKENS') {
                        $text = __('Content truncated. Increase Maximum Length to 2000+ for full content.');
                    }

                    if (!empty($text)) {
                        $results[] = $text;
                    }
                }
            } else {
                $errorBody = $response->body();
                throw new \Exception(__('Google API HTTP error (' . $response->status() . '): ') . $errorBody);
                }
            }

            if (empty($results)) {
                throw new \Exception(__('No content generated. Try increasing Maximum Length to 2000+ or simplify your prompt.'));
            }

            return $results;
    }

    private function getTemperature($creativity)
    {
        return match ($creativity) {
            'low' => 0.3,
            'medium' => 0.7,
            'high' => 1.0,
            default => 0.7
        };
    }
}
