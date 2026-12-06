<?php

namespace Workdo\AIAssistant\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\SensitiveSettingAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class AIAssistantSettingsController extends Controller
{
    public function index()
    {
        $providers = [
            'openai'    => [
                'name'   => 'OpenAI',
                'models' => ['gpt-4', 'gpt-4-turbo', 'gpt-3.5-turbo', 'gpt-4o', 'gpt-4o-mini', 'gpt-4.1', 'gpt-4.1-mini', 'gpt-4.1-nano', 'o3', 'o4-mini']
            ],
            'anthropic' => [
                'name'   => 'Anthropic (Claude)',
                'models' => ['claude-sonnet-4-5', 'claude-opus-4-1', 'claude-3-5-haiku-latest', 'claude-opus-4-8', 'claude-sonnet-4-6', 'claude-haiku-4-5-20251001']
            ],
            'google'    => [
                'name'   => 'Google (Gemini)',
                'models' => ['gemini-2.5-pro', 'gemini-2.5-flash', 'gemini-2.5-flash-lite', 'gemini-2.0-flash', 'gemini-2.0-flash-lite', 'gemini-flash-latest']
            ]
        ];

        return response()->json([
            'providers' => $providers
        ]);
    }

    public function store(Request $request, SensitiveSettingAuditService $audit)
    {
        if (Auth::user()->can('edit-ai-assistant-settings')) {
            $allowedKeys = ['ai_provider', 'ai_model', 'ai_api_key', 'clear_ai_api_key'];
            $submittedSettings = $request->input('settings', []);

            if (!is_array($submittedSettings) || array_diff(array_keys($submittedSettings), $allowedKeys) !== []) {
                throw ValidationException::withMessages([
                    'settings' => __('Invalid setting key submitted.'),
                ]);
            }

            $validator = Validator::make($request->all(), [
                'settings.ai_provider' => 'required|string|in:openai,anthropic,google',
                'settings.ai_model'    => 'required|string|max:255',
                'settings.ai_api_key'  => 'nullable|string|max:255',
                'settings.clear_ai_api_key' => 'nullable|boolean',
            ]);

            if ($validator->fails()) {
                return redirect()->back()
                    ->withErrors($validator)
                    ->with('error', __('Validation failed'));
            }

            $settings = array_intersect_key($submittedSettings, array_flip($allowedKeys));

            $clearApiKey = (bool) ($settings['clear_ai_api_key'] ?? false);
            $replacement = $settings['ai_api_key'] ?? null;
            $wasConfigured = filled(company_setting('ai_api_key'));

            if ($clearApiKey && filled($replacement)) {
                return redirect()->back()->withErrors([
                    'settings.ai_api_key' => __('Enter a replacement or clear the stored credential, not both.'),
                ]);
            }

            unset($settings['clear_ai_api_key']);

            if ($clearApiKey) {
                $settings['ai_api_key'] = null;
            } elseif (blank($settings['ai_api_key'] ?? null)) {
                unset($settings['ai_api_key']);

                if (blank(company_setting('ai_api_key'))) {
                    return redirect()->back()->withErrors([
                        'settings.ai_api_key' => __('An API key is required before enabling the AI Assistant.'),
                    ]);
                }
            }

            try {
                foreach ($settings as $key => $value) {
                    setSetting($key, $value, creatorId(), false);
                }

                $audit->recordSubmittedSecret('ai_assistant', 'ai_api_key', $wasConfigured, $replacement, $clearApiKey);

                return redirect()->back()->with('success', __('AI Assistant settings saved successfully.'));
            } catch (\Exception $e) {
                return redirect()->back()->with('error', __('Failed to update AI Assistant settings: ') . $e->getMessage());
            }
        } else {
            return redirect()->back()->with('error', __('Permission denied'));
        }
    }
}
