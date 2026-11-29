<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Tests\TestCase;

/** The Home page of the workspace navigation. */
class WorkspaceHomeTest extends TestCase
{
    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get(route('workspace.home'))->assertRedirect();
    }

    public function test_a_signed_in_company_opens_the_home_page(): void
    {
        $company = User::findOrFail(950);
        $this->actingAs($company)->withSession([
            AuthSessionService::SESSION_KEY => max(1, (int) ($company->security_version ?? 1)),
        ]);
        $version = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

        $response = $this->get(route('workspace.home'), ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => $version]);

        $response->assertOk();
        $this->assertSame('workspace/home', $response->json('component'));
    }
}
