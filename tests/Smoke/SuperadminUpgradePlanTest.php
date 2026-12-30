<?php

namespace Tests\Smoke;

use App\Models\Plan;
use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Super admin Users page: the WorkDo 8.7 "Upgrade Plan" action needs the
 * view-upgrade-plan permission, which migration 2026_12_28_000002 creates.
 */
class SuperadminUpgradePlanTest extends TestCase
{
    use DatabaseTransactions;

    private function actAs(User $user): void
    {
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);
    }

    public function test_superadmin_has_the_upgrade_plan_and_admin_hub_permissions(): void
    {
        $admin = User::where('type', 'superadmin')->orderBy('id')->firstOrFail();

        $this->assertTrue($admin->can('view-upgrade-plan'));
        $this->assertTrue($admin->can('view-admin-hub'));
    }

    public function test_superadmin_can_renew_a_company_plan_for_a_year(): void
    {
        Queue::fake();
        $admin = User::where('type', 'superadmin')->orderBy('id')->firstOrFail();
        $company = User::where('type', 'company')->where('active_plan', '>', 0)->orderBy('id')->firstOrFail();
        $plan = Plan::findOrFail($company->active_plan);

        $this->actAs($admin);
        $this->post(route('users.assign-plan', $company), ['plan_id' => $plan->id, 'duration' => 'Year'])
            ->assertSessionHas('success');

        $this->assertSame(now()->addYear()->toDateString(), substr((string) $company->fresh()->plan_expire_date, 0, 10));
    }

    public function test_a_company_cannot_assign_plans(): void
    {
        $company = User::where('type', 'company')->where('active_plan', '>', 0)->orderBy('id')->firstOrFail();
        $before = $company->plan_expire_date;

        $this->actAs($company);
        $this->post(route('users.assign-plan', $company), ['plan_id' => $company->active_plan, 'duration' => 'Year']);

        $this->assertEquals($before, $company->fresh()->plan_expire_date);
    }
}
