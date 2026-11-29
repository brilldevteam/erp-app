<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\File;
use App\Classes\Module;
use App\Services\SocialAuthSettingsService;
use App\Services\TimeClockDeviceService;
use App\Services\BrowserSettingsPayloadService;
use App\Services\CentralAISettingsService;
use Illuminate\Support\Arr;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): string|null
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        if (!$this->isInstalled()) {
            return [];
        }
        $locale = $request->user()->lang ?? $this->getSuperAdminLang();
        app()->setLocale($locale);

        // language file
        $languageFile = resource_path('lang/language.json');
        $availableLanguages = [];
        if (file_exists($languageFile)) {
            $languages = json_decode(file_get_contents($languageFile), true) ?? [];
            $availableLanguages = array_values($languages);
        }

        $socialAuthSettings = app(SocialAuthSettingsService::class);
        $browserSettings = app(BrowserSettingsPayloadService::class);

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()
                    ? array_merge(
                        $request->user()->toArray(),
                        [
                            'permissions' => $this->getUserPermissions($request->user()),
                            'roles' => $this->getUserRoles($request->user()),
                            'is_platform_support' => $request->user()->isPlatformSupport(),
                            'activatedPackages' => ActivatedModule(),
                        ]
                    )
                    : ['activatedPackages' => ActivatedModule()],
                'impersonating' => $request->session()->has('impersonator_id'),
                'lang' => $locale,
            ],
            'flash' => [
                'success' => $request->session()->get('success'),
                'error' => $request->session()->get('error'),
                'createdWarehouse' => $request->session()->get('createdWarehouse'),
                'createdCustomerUserId' => $request->session()->get('createdCustomerUserId'),
                'createdVendorUserId' => $request->session()->get('createdVendorUserId'),
            ],
            'packages' => (new Module())->allModules(),
            'adminAllSetting' => $request->user()
                ? $browserSettings->shared(getAdminAllSetting())
                : $browserSettings->shared(getAdminAllSetting(true)),
            'companyAllSetting' => $request->user()
                ? [
                    ...$browserSettings->shared(getCompanyAllSetting($request->user()->id)),
                    ...app(CentralAISettingsService::class)->availability(),
                ]
                : [],
            // The menu the company opens by default (a plain word) and whether this user may change it. Not a secret.
            'workspaceNav' => $request->user() && \App\Services\Workspace\WorkspaceDefault::appliesTo($request->user())
                ? ['default' => \App\Services\Workspace\WorkspaceDefault::get($request->user()), 'canManage' => \App\Services\Workspace\WorkspaceDefault::canManage($request->user())]
                : ['default' => 'classic', 'canManage' => false],
            'loginBrandSetting' => $request->user() ? [] : $this->getPublicLoginBrandSetting(),
            'imageUrlPrefix' =>  getImageUrlPrefix(),
            'baseUrl' =>  url('/'),
            'currencies' => config('default_currency.currencies', []),
            'availableLanguages' => $availableLanguages,
            'socialAuth' => $socialAuthSettings->publicStatus(),
            'timeClockDeviceAccess' => app(TimeClockDeviceService::class)->access($request),
        ];
    }

    public function onException($request, $exception)
    {
        if ($exception instanceof AuthorizationException) {
            return redirect()->route('users.index')->with('error', 'Permission denied');
        }

        return parent::onException($request, $exception);
    }

    /**
     * Get user permissions (placeholder - implement based on your permission system)
     */
    private function getUserPermissions($user): array
    {
        if (method_exists($user, 'getAllPermissions')) {
            return $user->getAllPermissions()->pluck('name')->toArray();
        }
        return [];
    }

    private function getUserRoles($user): array
    {
        if (method_exists($user, 'getRoleNames')) {
            return $user->getRoleNames()->toArray();
        }
        return [];
    }

    /**
     * Get superadmin language if user lang is not set
     */
    private function getSuperAdminLang(): string
    {
        return admin_setting('defaultLanguage') ? admin_setting('defaultLanguage') : 'en';
    }

    private function isInstalled(): bool
    {
        return File::exists(storage_path('installed'));
    }

    private function getPublicLoginBrandSetting(): array
    {
        $brandKeys = [
            'logo_dark',
            'logo_light',
            'favicon',
            'titleText',
            'footerText',
            'layoutDirection',
            'themeMode',
            'themeColor',
            'customColor',
        ];

        return Arr::only(getAdminAllSetting(true), $brandKeys);
    }
}
