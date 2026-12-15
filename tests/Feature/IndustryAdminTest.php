<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Industry\Industry;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/** The platform admin screen that sets a company's industry, and the starter categories. Runs in a rolled-back transaction. */
class IndustryAdminTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function company(): User
    {
        return User::factory()->create(['type' => 'company', 'created_by' => null, 'active_plan' => 1, 'plan_expire_date' => now()->addYear()]);
    }

    public function test_superadmin_sets_a_company_industry_and_tools_reset(): void
    {
        $admin = User::factory()->create(['type' => 'superadmin', 'created_by' => null]);
        $admin->assignRole('superadmin');
        $company = $this->company();
        setSetting(Industry::NEEDS_KEY, json_encode(['counter']), $company->id, false);

        $this->actingAs($admin)->post(route('industries.update', $company->id), ['industry' => 'construction'])->assertRedirect();

        $this->assertSame('construction', Setting::where('key', Industry::KEY)->where('created_by', $company->id)->value('value'));
        $this->assertNull(Industry::selectedNeeds($company->refresh()), 'ticked tools of the old industry are cleared');
    }

    public function test_a_company_cannot_use_the_admin_screen(): void
    {
        $company = $this->company();
        $company->assignRole('company');
        $other = $this->company();

        $this->actingAs($company)->post(route('industries.update', $other->id), ['industry' => 'retail'])->assertForbidden();
    }

    public function test_unknown_industry_is_rejected(): void
    {
        $admin = User::factory()->create(['type' => 'superadmin', 'created_by' => null]);
        $admin->assignRole('superadmin');
        $company = $this->company();

        $this->actingAs($admin)->post(route('industries.update', $company->id), ['industry' => 'spaceship'])->assertSessionHasErrors('industry');
    }

    public function test_every_profile_category_has_a_name_and_a_hex_colour(): void
    {
        foreach (config('industries.profiles') as $key => $profile) {
            foreach ($profile['categories'] ?? [] as $row) {
                $this->assertCount(2, $row, "{$key}: category must be [name, colour]");
                $this->assertMatchesRegularExpression('/^#[0-9A-Fa-f]{6}$/', $row[1], "{$key}: {$row[0]}");
            }
        }
    }
}
