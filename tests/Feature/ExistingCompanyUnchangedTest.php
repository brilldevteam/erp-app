<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Industry\Industry;
use App\Services\Onboarding\Onboarding;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * An existing customer must not notice any of the industry / onboarding / restaurant / construction work.
 * Self-contained (makes its own companies and roles, rolled back), so it can run on a scratch database.
 */
class ExistingCompanyUnchangedTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Role::firstOrCreate(['name' => 'company', 'guard_name' => 'web'], ['label' => 'Company']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function company(string $createdAt): User
    {
        $company = User::factory()->create(['type' => 'company', 'created_by' => null, 'active_plan' => 1, 'plan_expire_date' => now()->addYear()]);
        $company->assignRole('company');
        $company->forceFill(['created_at' => \Illuminate\Support\Carbon::parse($createdAt)])->save();

        return $company->refresh();
    }

    private function setting(User $u, string $key, string $value): void
    {
        Setting::create(['key' => $key, 'value' => $value, 'is_public' => 0, 'created_by' => $u->id]);
    }

    public function test_existing_company_gets_the_unrestricted_general_profile_and_no_wizard(): void
    {
        $old = $this->company('2026-06-01'); // no industry setting at all, like every live company today

        $this->assertFalse(Onboarding::isPending($old));
        $this->assertSame('general', Industry::keyFor($old));

        $shared = Industry::shared($old);
        $this->assertNull($shared['apps'], 'no app is hidden');
        $this->assertSame([], $shared['labels'], 'no word is replaced');
        $this->assertFalse($shared['canChange'], 'no new entry in Company Settings');
        $this->assertEqualsCanonicalizing(config('industries.restaurant_pages'), $shared['hiddenPages'], 'the only hidden pages are the brand-new restaurant pages');

        $addons = ['Account', 'Pos', 'Taskly', 'Hrm', 'Quotation', 'ProductService'];
        $this->assertSame($addons, Industry::limitAddons($old, $addons), 'no add-on is switched off');
    }

    public function test_existing_company_pages_work_and_new_pages_stay_out_of_reach(): void
    {
        $old = $this->company('2026-06-01');

        foreach (['/dashboard', '/workspace'] as $url) {
            $r = $this->actingAs($old)->get($url);
            $this->assertNotContains($r->getStatusCode(), [500], $url);
            $this->assertStringNotContainsString('/onboarding', (string) $r->headers->get('Location'), "{$url} must not send an existing company to the wizard");
        }
        foreach (['/pos/floor', '/pos/kitchen', '/pos/tables'] as $url) {
            $this->actingAs($old)->get($url)->assertRedirect(route('dashboard'));
        }
        $this->actingAs($old)->get(route('onboarding.show'))->assertRedirect(route('dashboard'));
        // The opt-in "change industry" page exists only for an owner who types its URL (no link is shown to them); opening it writes nothing.
        $this->actingAs($old)->get(route('onboarding.edit'))->assertOk();
        $this->assertNull(Setting::where('key', Industry::KEY)->where('created_by', $old->id)->value('value'));
    }

    public function test_deploy_migration_only_adds_the_done_flag_and_is_safe_to_repeat(): void
    {
        $lived = $this->company('2026-06-01');
        $window = $this->company('2026-12-14'); // signed up after the cutoff but before this release is deployed
        $this->setting($lived, 'company_name', 'Keep Me Ltd');
        $this->setting($lived, 'defaultCurrency', 'QAR');
        $before = Setting::where('created_by', $lived->id)->orderBy('key')->get(['key', 'value'])->toArray();
        $this->assertTrue(Onboarding::isPending($window), 'without the migration this one would see the wizard');

        $migration = require base_path('database/migrations/2026_12_13_000001_mark_existing_companies_onboarded.php');
        $migration->up();
        $migration->up(); // twice: no duplicate rows

        foreach ([$lived, $window] as $u) {
            $this->assertSame(1, Setting::where('key', Onboarding::DONE_KEY)->where('created_by', $u->id)->count());
            $this->assertFalse(Onboarding::isPending($u->refresh()));
        }
        $after = Setting::where('created_by', $lived->id)->where('key', '!=', Onboarding::DONE_KEY)->orderBy('key')->get(['key', 'value'])->toArray();
        $this->assertSame($before, $after, 'every other setting of the company is untouched');
        $this->assertSame('general', Industry::keyFor($lived));
    }

    public function test_a_brand_new_company_is_the_only_one_asked(): void
    {
        $new = $this->company('now');

        $this->assertTrue(Onboarding::isPending($new));
        $this->assertTrue(Industry::shared($new)['canChange']);
    }
}
