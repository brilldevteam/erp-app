<?php

namespace App\Services\Industry;

use App\Models\Setting;
use App\Models\User;

/**
 * Industry of a company (restaurant, construction, ...). Stored as one company setting (`industry`), like
 * WorkspaceDefault, so there is no migration; a company with no value is "general" and sees everything it does today.
 * The profiles live in config/industries.php.
 */
class Industry
{
    public const KEY = 'industry';

    public const NEEDS_KEY = 'onboarding_needs';

    public static function keys(): array
    {
        return array_keys(config('industries.profiles', []));
    }

    public static function companyId(User $user): int
    {
        return (int) (in_array($user->type, ['company', 'superadmin'], true) ? $user->id : $user->created_by);
    }

    /** Platform admins see the whole platform; only company users (and their staff/clients) are limited. */
    public static function appliesTo(User $user): bool
    {
        return $user->type !== 'superadmin';
    }

    public static function keyFor(User $user): string
    {
        if (! self::appliesTo($user)) {
            return config('industries.default', 'general');
        }
        $value = company_setting(self::KEY, self::companyId($user));

        return in_array($value, self::keys(), true) ? $value : config('industries.default', 'general');
    }

    public static function profileFor(User $user): array
    {
        $key = self::keyFor($user);
        $profile = ['key' => $key] + config("industries.profiles.{$key}", []);

        return self::applyNeeds($profile, self::selectedNeeds($user));
    }

    /** The needs the company ticked in onboarding (keys), or null when it never answered (nothing is switched off). */
    public static function selectedNeeds(User $user): ?array
    {
        $raw = self::appliesTo($user) ? company_setting(self::NEEDS_KEY, self::companyId($user)) : null;
        $list = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($list) ? array_values(array_filter($list, 'is_string')) : null;
    }

    /**
     * Switches off the add-ons and apps of needs that were not ticked. Anything no need lists stays on. Pure function.
     * With no profile needs, a null add-on or app list (no limit) or no answers, the profile is returned unchanged.
     */
    public static function applyNeeds(array $profile, ?array $selected): array
    {
        $needs = $profile['needs'] ?? [];
        if ($selected === null || $needs === []) {
            return $profile;
        }

        $tied = ['addons' => [], 'apps' => []];
        $kept = ['addons' => [], 'apps' => []];
        foreach ($needs as $need => $def) {
            foreach (['addons', 'apps'] as $what) {
                $tied[$what] = array_merge($tied[$what], $def[$what] ?? []);
                if (in_array($need, $selected, true)) {
                    $kept[$what] = array_merge($kept[$what], $def[$what] ?? []);
                }
            }
        }
        foreach (['addons', 'apps'] as $what) {
            if (isset($profile[$what]) && is_array($profile[$what])) {
                $profile[$what] = array_values(array_diff($profile[$what], array_diff($tied[$what], $kept[$what])));
            }
        }

        return $profile;
    }

    /**
     * Limits a list of active add-on names to the industry's allow-list (plus the always-on ones).
     * A null allow-list (general) leaves the list unchanged.
     */
    public static function limitAddons(User $user, array $activeAddons): array
    {
        return self::limit(self::profileFor($user), $activeAddons);
    }

    /** Pure form of limitAddons (no user, no database). */
    public static function limit(array $profile, array $activeAddons): array
    {
        $allowed = $profile['addons'] ?? null;
        if ($allowed === null) {
            return $activeAddons;
        }
        $allowed = array_merge($allowed, config('industries.always_addons', []));

        return array_values(array_intersect($activeAddons, $allowed));
    }

    /** What the browser needs: key, name, apps shown (always-on apps included), hidden pages, labels. */
    public static function shared(User $user): array
    {
        $profile = self::profileFor($user);
        $apps = $profile['apps'] ?? null;

        return [
            'key' => $profile['key'],
            'name' => $profile['name'] ?? $profile['key'],
            'apps' => $apps === null ? null : array_values(array_unique(array_merge($apps, config('industries.always_apps', [])))),
            'hiddenPages' => array_values(array_unique(array_merge($profile['hidden_pages'] ?? [], self::restaurantOnlyPages($profile['key'])))),
            'labels' => $profile['labels'] ?? [],
            // Whether the "Change industry and tools" entry is shown in Company Settings. Hidden for companies that existed
            // before industry profiles (created before `industries.onboarding_since`) until they have chosen an industry.
            'canChange' => self::canChange($user, $profile['key']),
        ];
    }

    public static function canChange(User $user, string $key): bool
    {
        if ($key !== config('industries.default', 'general')) {
            return true;
        }
        $since = config('industries.onboarding_since');

        return ! $since || ! $user->created_at || $user->created_at->gte(\Illuminate\Support\Carbon::parse($since));
    }

    /** POS pages that only a restaurant uses: hidden (menu and typed URL) for every other industry, "general" included. */
    public static function restaurantOnlyPages(string $industryKey): array
    {
        return in_array($industryKey, config('industries.restaurant_industries', []), true) ? [] : config('industries.restaurant_pages', []);
    }

    /** BOQ, claims and retention are a construction feature. */
    public static function allowsBoq(User $user): bool
    {
        return in_array(self::keyFor($user), config('industries.boq_industries', []), true);
    }

    public static function set(User $company, string $key): void
    {
        setSetting(self::KEY, $key, self::companyId($company), false);
    }

    /** Longest-prefix rule [prefix, app, group] for a URL path, from the workspace rules file (same rule as the browser). */
    public static function ruleFor(string $path): ?array
    {
        static $rules = null;
        if ($rules === null) {
            $file = base_path('resources/js/utils/workspace/module-rules.json');
            $rules = is_file($file) ? (json_decode(file_get_contents($file), true)['rules'] ?? []) : [];
            usort($rules, fn ($a, $b) => strlen($b[0]) <=> strlen($a[0]));
        }
        foreach ($rules as $rule) {
            if ($path === $rule[0] || str_starts_with($path, $rule[0] . '/')) {
                return $rule;
            }
        }

        return null;
    }

    /**
     * May this company open this page? A page is blocked when its app is not part of the industry, or its URL is in the
     * profile's hidden pages. Pages no rule knows about (settings, profile, ...) are always allowed. Pure function.
     */
    public static function pageAllowed(array $shared, string $path): bool
    {
        $path = '/' . trim($path, '/');
        foreach ($shared['hiddenPages'] ?? [] as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix . '/')) {
                return false;
            }
        }
        $apps = $shared['apps'] ?? null;
        if ($apps === null) {
            return true;
        }
        $rule = self::ruleFor($path);

        return $rule === null || in_array($rule[1], $apps, true);
    }
}
