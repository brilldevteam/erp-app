<?php

namespace App\Services\Onboarding;

use App\Models\Setting;
use App\Models\User;
use App\Services\Industry\Industry;

/**
 * First-sign-in questions of a company. Everything is stored as company settings (no schema change):
 * onboarding_completed ('1'), onboarding_answers (JSON: staff_size, branches), plus the settings the answers fill
 * (company_name, company_country, registration_number, tax_number, industry, onboarding_needs).
 * Existing companies are marked completed by the migration that ships with this, so only new companies see it.
 */
class Onboarding
{
    public const DONE_KEY = 'onboarding_completed';

    public const ANSWERS_KEY = 'onboarding_answers';

    public const STAFF_SIZES = ['1-5', '6-20', '21-50', '51-200', '200+'];

    public const BRANCHES = ['1', '2-3', '4-10', '10+'];

    /** Only the company owner account answers; staff and clients never see the wizard, platform admins neither. */
    public static function appliesTo(User $user): bool
    {
        return $user->type === 'company';
    }

    /**
     * Only a brand-new company owner is asked, and only once. Three guards, so an existing customer can never see it:
     * the company must have been created on or after `industries.onboarding_since`, the answer is read straight from the
     * database (company settings are cached for good, so a value written outside the app would not be seen), and a
     * completed or skipped company is never asked again.
     */
    public static function isPending(User $user): bool
    {
        if (! self::appliesTo($user)) {
            return false;
        }
        $since = config('industries.onboarding_since');
        if ($since && $user->created_at && $user->created_at->lt(\Illuminate\Support\Carbon::parse($since))) {
            return false;
        }

        return Setting::where('key', self::DONE_KEY)->where('created_by', $user->id)->value('value') !== '1';
    }

    /** What the wizard page needs: the industries with their checklists (plan-aware), and the current answers. */
    public static function page(User $user): array
    {
        $planAddons = ActivatedModule($user->id, true);
        $profiles = [];
        foreach (config('industries.profiles') as $key => $profile) {
            $needs = [];
            foreach ($profile['needs'] ?? [] as $needKey => $need) {
                $addons = $need['addons'] ?? [];
                $needs[] = [
                    'key' => $needKey,
                    'label' => $need['label'],
                    'hint' => $need['hint'] ?? '',
                    // A need whose add-ons are all outside the company's plan cannot be switched on here.
                    'available' => $addons === [] || count(array_intersect($addons, $planAddons)) > 0,
                ];
            }
            $profiles[] = ['key' => $key, 'name' => $profile['name'], 'description' => $profile['description'] ?? '', 'needs' => $needs];
        }

        $answers = json_decode((string) company_setting(self::ANSWERS_KEY, $user->id), true) ?: [];

        return [
            'profiles' => $profiles,
            'current' => [
                'company_name' => company_setting('company_name', $user->id) ?: $user->name,
                'company_country' => company_setting('company_country', $user->id) ?: 'Qatar',
                'registration_number' => company_setting('registration_number', $user->id) ?: '',
                'tax_number' => company_setting('tax_number', $user->id) ?: '',
                'industry' => Industry::keyFor($user),
                'needs' => Industry::selectedNeeds($user),
                'staff_size' => $answers['staff_size'] ?? null,
                'branches' => $answers['branches'] ?? null,
            ],
        ];
    }

    /** Saves the answers. Needs are limited to the chosen industry's checklist. */
    public static function save(User $user, array $data): void
    {
        $industry = $data['industry'];
        $valid = array_keys(config("industries.profiles.{$industry}.needs", []));
        $needs = array_values(array_intersect($valid, $data['needs'] ?? []));

        foreach (['company_name', 'company_country', 'registration_number', 'tax_number'] as $field) {
            if (filled($data[$field] ?? null)) {
                setSetting($field, $data[$field], $user->id, false);
            }
        }
        Industry::set($user, $industry);
        \App\Services\Industry\IndustryDefaults::apply($user, $industry);
        // An industry with no checklist (general) keeps everything on, so no answer is stored for it.
        setSetting(Industry::NEEDS_KEY, $valid === [] ? '' : json_encode($needs), $user->id, false);
        setSetting(self::ANSWERS_KEY, json_encode([
            'staff_size' => $data['staff_size'] ?? null,
            'branches' => $data['branches'] ?? null,
        ]), $user->id, false);
        self::complete($user);
    }

    public static function complete(User $user): void
    {
        setSetting(self::DONE_KEY, '1', $user->id, false);
    }
}
