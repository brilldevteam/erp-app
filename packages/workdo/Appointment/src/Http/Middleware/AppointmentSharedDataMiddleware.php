<?php

namespace Workdo\Appointment\Http\Middleware;

use App\Classes\Module;
use App\Models\Setting;
use App\Models\User;
use App\Services\BrowserSettingsPayloadService;
use Workdo\Appointment\Models\AppointmentSetting;

use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;

class AppointmentSharedDataMiddleware
{
    public function handle(Request $request, Closure $next)
    {
        if (str_starts_with($request->route()?->getName() ?? '', 'appointment.public.')) {
            $userId            = $this->getUserIdFromRequest($request);
            $user              = User::find($userId);
            $userSlug          = $request->route('userSlug');
            $sanitizedUserSlug = $userSlug ? htmlspecialchars($userSlug, ENT_QUOTES, 'UTF-8') : null;
            $companySettings   = getCompanyAllSetting($userId);
            $defaultLanguage   = company_setting('defaultLanguage', $userId) ?? $user?->lang ?? admin_setting('defaultLanguage') ?? 'en';

            // Check if this is a full page reload / hard refresh (browser direct GET navigation)
            $isFullPageReload  = $request->isMethod('GET') && !$request->header('X-Inertia');
            $selectedLanguage  = $request->header('X-Frontend-Language') 
                ?? $request->cookie('appointment_frontend_lang') 
                ?? ($_COOKIE['appointment_frontend_lang'] ?? null);

            if ($isFullPageReload || empty($selectedLanguage)) {
                $activeLanguage = $defaultLanguage;
                if (isset($_COOKIE['appointment_frontend_lang'])) {
                    \Illuminate\Support\Facades\Cookie::queue(
                        \Illuminate\Support\Facades\Cookie::forget('appointment_frontend_lang')
                    );
                }
            } else {
                $activeLanguage = $selectedLanguage;
            }

            // The language comes from the visitor's browser: accept only a plain language code.
            if (!is_string($activeLanguage) || !preg_match('/^[a-z]{2}(-[a-z]{2})?$/i', $activeLanguage)) {
                $activeLanguage = 'en';
            }

            app()->setLocale($activeLanguage);

            $rtlLanguages    = ['ar', 'he'];
            $layoutDirection = (isset($companySettings['site_rtl']) && $companySettings['site_rtl'] === 'on') || in_array($activeLanguage, $rtlLanguages) ? 'rtl' : 'ltr';

            $appointmentSettings = $this->getAppointmentSettings($userId);

            Inertia::share([
                // Public page: only display settings, never API keys or passwords.
                'companyAllSetting'   => app(BrowserSettingsPayloadService::class)->shared($companySettings),
                'appointmentSettings' => $appointmentSettings,
                'userSlug'            => $sanitizedUserSlug,
                'locale'              => $activeLanguage,
                'defaultLanguage'     => $defaultLanguage,
                'auth'                => [
                    'user'             => ['activatedPackages' => ActivatedModule($userId ?? null)],
                    'lang'             => $activeLanguage,
                    'layout_direction' => $layoutDirection,
                ],
                'packages'            => (new Module())->allModules(),
                'imageUrlPrefix'      => $user ? getImageUrlPrefix() : url('/'),
            ]);
        }

        return $next($request);
    }

    private function getUserIdFromRequest(Request $request): int
    {
        $userSlug = $request->route('userSlug');
        if ($userSlug) {
            try {
                $user = User::where('slug', $userSlug)->first();
                if ($user) {
                    return $user->id;
                }
            } catch (\Exception $e) {
                \Log::error('Database error in AppointmentSharedDataMiddleware: ' . $e->getMessage());
                abort(500, 'Database error');
            }
        }

        abort(404, 'Appointment page not found');
    }

    private function getAppointmentSettings($userId): array
    {
        $settings = AppointmentSetting::getAllByCompany($userId);

        return [
            // The add-on's own image files are not public: with no logo set, the page shows its icon and title.
            'logo_dark'                => $settings['logo_dark'] ?? '',
            'favicon'                  => $settings['favicon'] ?? '',
            'title_text'               => $settings['title_text'] ?? 'MeetSpace',
            'footer_text'              => $settings['footer_text'] ?? '',
            'terms_conditions_enabled' => isset($settings['terms_conditions']) ? (bool) (json_decode($settings['terms_conditions'], true)['enabled'] ?? true) : true,
            'privacy_policy_enabled'   => isset($settings['privacy_policy']) ? (bool) (json_decode($settings['privacy_policy'], true)['enabled'] ?? true) : true,
        ];
    }
}
