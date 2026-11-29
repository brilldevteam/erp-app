<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use App\Services\Workspace\WorkspaceDefault;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Workspace Phase 3: the company-wide default menu. A company admin sets it, other people cannot, and one company's
 * choice never reaches another company. Runs inside a transaction that is rolled back, so no data is kept.
 */
class WorkspaceDefaultTest extends TestCase
{
    use DatabaseTransactions;

    private const COMPANY = 950;

    private const OTHER_COMPANY = 1215;

    private function signIn(User $user): void
    {
        $this->actingAs($user)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1)),
        ]);
    }

    private function inertia(string $url)
    {
        $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        return $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version]);
    }

    /** A staff user of the test company who holds no role, so no permission. */
    private function powerless(int $company = self::COMPANY): User
    {
        return User::forceCreate(['name' => 'No Access Test', 'email' => 'no-access-' . uniqid() . '@example.test', 'password' => bcrypt('x'),
            'type' => 'staff', 'created_by' => $company, 'is_enable_login' => 1]);
    }

    private function assertNotWorkspace($response): void
    {
        $this->assertStringNotContainsString('workspace', (string) $response->headers->get('Location'));
    }

    public function test_company_admin_can_set_the_default_and_it_is_shared_with_the_page(): void
    {
        $admin = User::findOrFail(self::COMPANY);
        $this->signIn($admin);

        $this->post(route('workspace.default.update'), ['mode' => 'workspace'])->assertRedirect();
        $this->assertSame('workspace', WorkspaceDefault::get($admin));

        $shared = $this->inertia(route('workspace.home'))->json('props.workspaceNav');
        $this->assertSame(['default' => 'workspace', 'canManage' => true], $shared);

        $this->post(route('workspace.default.update'), ['mode' => 'classic'])->assertRedirect();
        $this->assertSame('classic', WorkspaceDefault::get($admin));
    }

    public function test_unknown_values_are_refused(): void
    {
        $admin = User::findOrFail(self::COMPANY);
        $this->signIn($admin);
        WorkspaceDefault::set($admin, 'classic');

        $this->post(route('workspace.default.update'), ['mode' => 'something-else'])->assertSessionHasErrors('mode');
        $this->post(route('workspace.default.update'), [])->assertSessionHasErrors('mode');
        $this->assertSame('classic', WorkspaceDefault::get($admin));
    }

    public function test_a_person_without_the_settings_permission_cannot_change_it(): void
    {
        $admin = User::findOrFail(self::COMPANY);
        WorkspaceDefault::set($admin, 'classic');

        $staff = $this->powerless();
        $this->signIn($staff);

        // The app either answers 403 or sends the person back with a permission message; both refuse the change.
        $response = $this->post(route('workspace.default.update'), ['mode' => 'workspace']);
        $this->assertContains($response->getStatusCode(), [302, 403]);
        $this->assertSame('classic', WorkspaceDefault::get($admin));
        $this->assertFalse(WorkspaceDefault::canManage($staff));
    }

    public function test_staff_get_their_own_companys_default_and_never_another_companys(): void
    {
        $company = User::findOrFail(self::COMPANY);
        $other = User::findOrFail(self::OTHER_COMPANY);
        WorkspaceDefault::set($company, 'classic');
        WorkspaceDefault::set($other, 'workspace');

        $this->assertSame('classic', WorkspaceDefault::get($company));
        $this->assertSame('workspace', WorkspaceDefault::get($other));

        $staffOfCompany = $this->powerless(self::COMPANY);
        $staffOfOther = $this->powerless(self::OTHER_COMPANY);
        $this->assertSame('classic', WorkspaceDefault::get($staffOfCompany));
        $this->assertSame('workspace', WorkspaceDefault::get($staffOfOther));

        // Changing one company leaves the other alone.
        WorkspaceDefault::set($company, 'workspace');
        WorkspaceDefault::set($other, 'classic');
        $this->assertSame('workspace', WorkspaceDefault::get($staffOfCompany));
        $this->assertSame('classic', WorkspaceDefault::get($staffOfOther));
        $this->assertFalse(WorkspaceDefault::canManage($staffOfCompany));
    }

    public function test_the_default_is_classic_until_someone_sets_it(): void
    {
        $staff = $this->powerless();
        \App\Models\Setting::where('key', WorkspaceDefault::KEY)->where('created_by', self::COMPANY)->delete();

        $this->assertSame('classic', WorkspaceDefault::get($staff));
    }

    public function test_the_dashboard_lands_on_home_only_when_the_company_default_is_workspace(): void
    {
        $admin = User::findOrFail(self::COMPANY);
        $this->signIn($admin);

        WorkspaceDefault::set($admin, 'workspace');
        $this->get(route('dashboard'))->assertRedirect(route('workspace.home', ['landing' => 1]));

        // Home sends people who chose the classic menu themselves here, so it must not bounce back.
        $this->assertNotWorkspace($this->get(route('dashboard', ['classic' => 1])));

        WorkspaceDefault::set($admin, 'classic');
        $this->assertNotWorkspace($this->get(route('dashboard')));
    }
}
