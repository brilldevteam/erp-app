<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Industry\Industry;
use App\Services\Onboarding\Onboarding;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** Who may see and use the onboarding wizard, and that an existing company never does. Rolled-back transaction. */
class OnboardingAccessTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function company(string $createdAt = 'now'): User
    {
        $company = User::factory()->create(['type' => 'company', 'created_by' => null, 'active_plan' => 1, 'plan_expire_date' => now()->addYear()]);
        $company->assignRole('company');
        $company->forceFill(['created_at' => \Illuminate\Support\Carbon::parse($createdAt)])->save();

        return $company->refresh();
    }

    private function payload(array $over = []): array
    {
        return $over + ['company_name' => 'Test Co', 'industry' => 'restaurant', 'needs' => [], 'staff_size' => '1-5', 'branches' => '1'];
    }

    public function test_existing_company_never_sees_the_wizard(): void
    {
        $old = $this->company('2026-06-01');

        $this->assertFalse(Onboarding::isPending($old));
        $this->actingAs($old)->get(route('onboarding.show'))->assertRedirect(route('dashboard'));
        $this->actingAs($old)->get('/workspace')->assertOk();
        $this->actingAs($old)->post(route('onboarding.store'), $this->payload())->assertForbidden();
        $this->assertNull(Setting::where('key', Industry::KEY)->where('created_by', $old->id)->value('value'), 'nothing was changed');
    }

    public function test_new_company_is_sent_to_the_wizard_once_and_it_is_final(): void
    {
        $new = $this->company();

        $this->assertTrue(Onboarding::isPending($new));
        $this->actingAs($new)->get(route('dashboard'))->assertRedirect(route('onboarding.show'));
        $this->actingAs($new)->post(route('onboarding.store'), $this->payload(['needs' => ['bogus_need_key']]))->assertRedirect(route('dashboard'));

        $this->assertSame('restaurant', Setting::where('key', Industry::KEY)->where('created_by', $new->id)->value('value'));
        $this->assertSame([], Industry::selectedNeeds($new->refresh()), 'unknown need keys are dropped');
        $this->actingAs($new)->post(route('onboarding.store'), $this->payload(['industry' => 'retail']))->assertForbidden();
        $this->actingAs($new)->get(route('onboarding.show'))->assertRedirect(route('dashboard'));
    }

    public function test_only_the_company_owner_may_use_the_wizard_endpoints(): void
    {
        $company = $this->company();
        $staff = User::factory()->create(['type' => 'staff', 'created_by' => $company->id]);
        $admin = User::factory()->create(['type' => 'superadmin', 'created_by' => null]);
        $admin->assignRole('superadmin');

        foreach ([$staff, $admin] as $who) {
            $this->actingAs($who)->get(route('onboarding.show'))->assertForbidden();
            $this->actingAs($who)->get(route('onboarding.edit'))->assertForbidden();
            $this->actingAs($who)->post(route('onboarding.store'), $this->payload())->assertForbidden();
            $this->actingAs($who)->post(route('onboarding.update'), $this->payload())->assertForbidden();
            $this->actingAs($who)->post(route('onboarding.skip'))->assertForbidden();
        }
        $this->actingAs($staff)->get(route('industries.index'))->assertForbidden();
        $this->actingAs($company)->get(route('industries.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('industries.index'))->assertOk();
        $this->assertNull(Setting::where('key', Industry::KEY)->where('created_by', $company->id)->value('value'));
    }

    public function test_unknown_industry_and_oversized_input_are_rejected(): void
    {
        $company = $this->company();
        $this->actingAs($company)->post(route('onboarding.store'), $this->payload(['industry' => 'spaceship']))->assertSessionHasErrors('industry');
        $this->actingAs($company)->post(route('onboarding.store'), $this->payload(['staff_size' => 'huge']))->assertSessionHasErrors('staff_size');
        $this->actingAs($company)->post(route('onboarding.store'), $this->payload(['company_name' => str_repeat('a', 300)]))->assertSessionHasErrors('company_name');
        $this->assertTrue(Onboarding::isPending($company->refresh()), 'a rejected form does not finish the wizard');
    }

    public function test_owner_edit_writes_only_to_its_own_company(): void
    {
        $a = $this->company('2026-06-01');
        $b = $this->company('2026-06-01');
        $this->actingAs($a)->post(route('onboarding.update'), $this->payload(['industry' => 'construction', 'user_id' => $b->id, 'created_by' => $b->id]))->assertRedirect();

        $this->assertSame('construction', Setting::where('key', Industry::KEY)->where('created_by', $a->id)->value('value'));
        $this->assertNull(Setting::where('key', Industry::KEY)->where('created_by', $b->id)->value('value'));
    }

    public function test_percent_encoded_url_cannot_slip_past_the_page_guard(): void
    {
        $company = $this->company('2026-06-01');
        Industry::set($company, 'accounting');
        $this->actingAs($company)->get('/pos/orders')->assertRedirect(route('dashboard'));
        $this->actingAs($company)->get('/%70os/orders')->assertRedirect(route('dashboard'));
    }
}
