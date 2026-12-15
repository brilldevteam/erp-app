<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Keeps config/industries.php honest: real packages, real workspace apps, a safe default. */
class IndustryProfilesTest extends TestCase
{
    private function apps(): array
    {
        $data = json_decode(file_get_contents(base_path('resources/js/utils/workspace/module-rules.json')), true, 512, JSON_THROW_ON_ERROR);

        return array_column($data['modules'], 'id');
    }

    public function test_default_profile_exists_and_limits_nothing(): void
    {
        $default = config('industries.default');
        $profile = config("industries.profiles.{$default}");
        $this->assertNotNull($profile);
        $this->assertNull($profile['addons']);
        $this->assertNull($profile['apps']);
    }

    public function test_profiles_only_name_real_packages_and_apps(): void
    {
        $packages = array_map('basename', glob(base_path('packages/workdo/*'), GLOB_ONLYDIR));
        $apps = $this->apps();

        foreach (config('industries.profiles') as $key => $profile) {
            foreach ($profile['addons'] ?? [] as $addon) {
                $this->assertContains($addon, $packages, "{$key}: unknown add-on {$addon}");
            }
            foreach ($profile['apps'] ?? [] as $app) {
                $this->assertContains($app, $apps, "{$key}: unknown app {$app}");
            }
        }
        foreach (config('industries.always_addons') as $addon) {
            $this->assertContains($addon, $packages);
        }
    }

    public function test_limit_keeps_only_allowed_and_always_on(): void
    {
        $profile = ['addons' => ['Pos']];
        $kept = \App\Services\Industry\Industry::limit($profile, ['Pos', 'Taskly', 'ProductService']);
        $this->assertEqualsCanonicalizing(['Pos', 'ProductService'], $kept);

        $all = ['Pos', 'Taskly'];
        $this->assertSame($all, \App\Services\Industry\Industry::limit(['addons' => null], $all));
    }

    public function test_needs_only_name_real_packages_and_apps(): void
    {
        $packages = array_map('basename', glob(base_path('packages/workdo/*'), GLOB_ONLYDIR));
        $apps = $this->apps();

        foreach (config('industries.profiles') as $key => $profile) {
            foreach ($profile['needs'] ?? [] as $need => $def) {
                foreach ($def['addons'] as $addon) {
                    $this->assertContains($addon, $packages, "{$key}.{$need}: unknown add-on {$addon}");
                    $this->assertContains($addon, $profile['addons'], "{$key}.{$need}: {$addon} is not in the industry's add-on list");
                }
                foreach ($def['apps'] as $app) {
                    $this->assertContains($app, $apps, "{$key}.{$need}: unknown app {$app}");
                    $this->assertContains($app, $profile['apps'], "{$key}.{$need}: {$app} is not in the industry's app list");
                }
            }
        }
    }

    public function test_unticked_needs_switch_their_addons_and_apps_off(): void
    {
        $profile = [
            'addons' => ['Account', 'Pos', 'Hrm'],
            'apps' => ['sales', 'pos', 'hr'],
            'needs' => [
                'counter' => ['addons' => ['Pos'], 'apps' => ['pos']],
                'staff' => ['addons' => ['Hrm'], 'apps' => ['hr']],
            ],
        ];
        $result = \App\Services\Industry\Industry::applyNeeds($profile, ['counter']);
        $this->assertSame(['Account', 'Pos'], $result['addons']);
        $this->assertSame(['sales', 'pos'], $result['apps']);

        // Never answered: nothing is switched off.
        $this->assertSame($profile, \App\Services\Industry\Industry::applyNeeds($profile, null));
        // Industry without a checklist (general): unchanged.
        $general = ['addons' => null, 'apps' => null];
        $this->assertSame($general, \App\Services\Industry\Industry::applyNeeds($general, []));
    }

    public function test_companies_created_before_the_release_are_never_onboarded(): void
    {
        $old = new \App\Models\User(['type' => 'company']);
        $old->id = 987654;
        $old->created_at = \Illuminate\Support\Carbon::parse('2026-06-01');
        $this->assertFalse(\App\Services\Onboarding\Onboarding::isPending($old));

        $staff = new \App\Models\User(['type' => 'staff']);
        $staff->created_at = now();
        $this->assertFalse(\App\Services\Onboarding\Onboarding::isPending($staff));
    }

    public function test_pages_of_apps_outside_the_industry_are_blocked(): void
    {
        $shared = ['apps' => ['sales', 'accounting', 'admin', 'tools'], 'hiddenPages' => ['/sales-returns']];
        $industry = \App\Services\Industry\Industry::class;

        $this->assertTrue($industry::pageAllowed($shared, '/sales-invoices'));
        $this->assertTrue($industry::pageAllowed($shared, '/account/customers'));
        $this->assertFalse($industry::pageAllowed($shared, '/pos/orders'), 'POS is not part of this industry');
        $this->assertFalse($industry::pageAllowed($shared, '/purchase-orders'));
        $this->assertFalse($industry::pageAllowed($shared, '/sales-returns'), 'hidden page');
        $this->assertTrue($industry::pageAllowed($shared, '/settings'), 'pages without a rule are always allowed');
        $this->assertTrue($industry::pageAllowed(['apps' => null, 'hiddenPages' => []], '/pos/orders'), 'general limits nothing');
    }

    public function test_restaurant_pages_are_hidden_for_every_other_industry(): void
    {
        $industry = \App\Services\Industry\Industry::class;
        $this->assertSame([], $industry::restaurantOnlyPages('restaurant'));
        foreach (['general', 'retail', 'construction', 'accounting', 'trading'] as $key) {
            $hidden = $industry::restaurantOnlyPages($key);
            $this->assertContains('/pos/floor', $hidden, $key);
            $shared = ['apps' => null, 'hiddenPages' => $hidden];
            $this->assertFalse($industry::pageAllowed($shared, '/pos/kitchen'), $key);
            $this->assertFalse($industry::pageAllowed($shared, '/pos/dine-in/5'), $key);
            $this->assertTrue($industry::pageAllowed($shared, '/pos/create'), 'normal POS stays');
        }
    }
}
