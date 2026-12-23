<?php

namespace Tests\Smoke;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use Workdo\HrAdvanced\Models\HrTwoFactor;
use Workdo\HrAdvanced\Services\Security\TwoFactorService;

require_once __DIR__ . '/HrAdvancedExitTestHelpers.php';

/** HR Advanced: two-step sign-in for HR, payroll and GM roles (authenticator app). Scratch database only. */
class HrAdvancedTwoFactorTest extends TestCase
{
    use DatabaseTransactions;
    use HrAdvancedExitTestHelpers;

    private function hrUser(): User
    {
        Role::firstOrCreate(['name' => 'hr', 'guard_name' => 'web'], ['label' => 'HR']);
        $u = $this->staff($this->company, ['view-hra-profiles', 'view-hra-exit', 'manage-hra-money-settings']);
        $u->assignRole('hr');

        return $u->fresh();
    }

    private function clearLimits(User $u): void
    {
        RateLimiter::clear('hra-2fa-m:' . $u->id);
        RateLimiter::clear('hra-2fa-q:' . $u->id);
    }

    private function svc(): TwoFactorService
    {
        return app(TwoFactorService::class);
    }

    /** Sets 2FA up for $u through the real endpoints and returns [secret, recoveryCodes]. */
    private function enrol(User $u): array
    {
        $this->signIn($u);
        $this->get(route('hra.two-factor.setup'))->assertOk();
        $secret = HrTwoFactor::where('user_id', $u->id)->firstOrFail()->secret;
        $resp = $this->post(route('hra.two-factor.confirm'), ['code' => (new Google2FA())->getCurrentOtp($secret)]);
        $resp->assertRedirect(route('hra.two-factor.setup'));
        $codes = session('recovery_codes');
        $this->assertCount(8, $codes);

        return [$secret, $codes];
    }

    public function test_a_role_in_the_list_is_sent_to_set_up_then_to_the_code_page_and_others_pass(): void
    {
        $hr = $this->hrUser();
        $this->signIn($hr);
        $this->get(route('hra.exits.index'))->assertRedirect(route('hra.two-factor.setup'));

        $plain = $this->staff($this->company, ['view-hra-exit']); // no role in the list
        $this->signIn($plain);
        $this->get(route('hra.exits.index'))->assertOk();

        $this->signIn($this->company); // the company owner is not in the list
        $this->get(route('hra.exits.index'))->assertOk();
    }

    public function test_setup_confirm_then_a_new_session_must_enter_a_code_and_a_code_works_only_once(): void
    {
        $hr = $this->hrUser();
        [$secret, $codes] = $this->enrol($hr);
        $this->get(route('hra.exits.index'))->assertOk(); // confirming verified this session

        // a fresh session (new browser)
        $this->flushSession();
        $this->signIn($hr);
        $this->get(route('hra.exits.index'))->assertRedirect(route('hra.two-factor.challenge'));
        $this->post(route('hra.exits.index'), [])->assertRedirect(route('hra.two-factor.challenge'));

        $g = new Google2FA();
        $this->post(route('hra.two-factor.verify'), ['code' => '000000'])->assertSessionHasErrors('code');
        $step = HrTwoFactor::where('user_id', $hr->id)->value('last_used_step');
        $this->assertNotNull($step);

        // the code used at confirmation cannot be replayed; the next 30-second code is accepted
        $next = $g->oathTotp($secret, (int) $step + 1);
        $this->post(route('hra.two-factor.verify'), ['code' => $next])->assertSessionHasNoErrors();
        $this->get(route('hra.exits.index'))->assertOk();

        $this->flushSession();
        $this->signIn($hr);
        $this->clearLimits($hr);
        $this->post(route('hra.two-factor.verify'), ['code' => $next])->assertSessionHasErrors('code');
    }

    public function test_a_recovery_code_works_once_and_the_stored_values_are_encrypted(): void
    {
        $hr = $this->hrUser();
        [$secret, $codes] = $this->enrol($hr);
        $this->flushSession();
        $this->signIn($hr);

        $this->post(route('hra.two-factor.verify'), ['code' => strtolower(substr($codes[0], 0, 5)) . '-' . substr($codes[0], 5)])->assertSessionHasNoErrors();
        $this->assertSame(7, $this->svc()->recoveryLeft($hr));

        $this->flushSession();
        $this->signIn($hr);
        $this->post(route('hra.two-factor.verify'), ['code' => $codes[0]])->assertSessionHasErrors('code');

        $raw = DB::table('hra_two_factor')->where('user_id', $hr->id)->first();
        $this->assertStringNotContainsString($secret, $raw->secret);
        $this->assertStringNotContainsString($codes[1], (string) $raw->recovery_codes);
    }

    public function test_wrong_codes_are_rate_limited(): void
    {
        $hr = $this->hrUser();
        $this->enrol($hr);
        $this->flushSession();
        $this->signIn($hr);
        $this->clearLimits($hr);
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('hra.two-factor.verify'), ['code' => '111111']);
        }
        $this->post(route('hra.two-factor.verify'), ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertStringContainsString('Too many', session('errors')->first('code'));
    }

    public function test_the_session_expires_after_the_company_hours_and_the_rule_can_be_switched_off(): void
    {
        $hr = $this->hrUser();
        $this->enrol($hr);
        $this->get(route('hra.exits.index'))->assertOk();

        $this->withSession([TwoFactorService::SESSION_KEY => now()->subHours(9)->getTimestamp()]);
        $this->get(route('hra.exits.index'))->assertRedirect(route('hra.two-factor.challenge'));

        $this->signIn($this->company);
        $this->put(route('hra.two-factor.settings'), ['required' => 0, 'roles' => 'hr', 'hours' => 8])->assertSessionHasNoErrors();
        $this->flushSession();
        $this->signIn($hr);
        $this->get(route('hra.exits.index'))->assertOk();
        $this->assertTrue((bool) DB::table('hra_audit_logs')->where('created_by', $this->company->id)->where('field', 'two_factor_required')->exists());
    }

    public function test_only_the_settings_permission_reaches_the_admin_page_and_a_reset_forces_a_new_setup(): void
    {
        $hr = $this->hrUser();
        $this->enrol($hr);

        $nobody = $this->staff($this->company, ['view-hra-exit']);
        $this->signIn($nobody);
        $this->get(route('hra.two-factor.admin'))->assertRedirect();
        $this->post(route('hra.two-factor.reset'), ['user_id' => $hr->id])->assertRedirect();
        $this->assertTrue($this->svc()->isSetUp($hr), 'a user without the permission cannot reset');

        $this->signIn($this->company);
        $props = $this->props(route('hra.two-factor.admin'));
        $this->assertSame('on', collect($props['users'])->firstWhere('id', $hr->id)['status']);
        $this->post(route('hra.two-factor.reset'), ['user_id' => $hr->id])->assertSessionHasNoErrors();
        $this->assertFalse($this->svc()->isSetUp($hr));

        // another company's user cannot be reset
        $outsider = $this->staff($this->other, []);
        $this->post(route('hra.two-factor.reset'), ['user_id' => $outsider->id])->assertNotFound();
    }

    public function test_an_unverified_session_cannot_reset_or_switch_off_two_factor(): void
    {
        $hr = $this->hrUser();
        $this->enrol($hr);
        $this->flushSession();
        $this->signIn($hr); // enrolled but not verified in this session (a stolen cookie)

        $this->post(route('hra.two-factor.reset'), ['user_id' => $hr->id])->assertRedirect(route('hra.two-factor.challenge'));
        $this->put(route('hra.two-factor.settings'), ['required' => 0, 'roles' => 'hr', 'hours' => 8])->assertRedirect(route('hra.two-factor.challenge'));
        $this->get(route('hra.two-factor.admin'))->assertRedirect(route('hra.two-factor.challenge'));
        $this->get(route('hra.two-factor.setup'))->assertRedirect(route('hra.two-factor.challenge'));
        $this->assertTrue($this->svc()->isSetUp($hr));
        $this->assertTrue($this->svc()->required($this->company->id));
    }

    public function test_a_delegate_cannot_reset_the_owner_and_wrong_codes_lock_per_user_not_per_ip(): void
    {
        $owner = $this->company;
        Role::firstOrCreate(['name' => 'hr', 'guard_name' => 'web'], ['label' => 'HR']);
        $owner->assignRole('hr');
        $this->svc()->saveSettings($owner->id, ['required' => 1, 'roles' => 'hr', 'hours' => 8], $owner->id);
        $this->enrol($owner->fresh());
        $delegate = $this->staff($this->company, ['manage-hra-money-settings']);
        $this->signIn($delegate);
        $this->post(route('hra.two-factor.reset'), ['user_id' => $owner->id])->assertRedirect();
        $this->assertTrue($this->svc()->isSetUp($owner->fresh()), 'only the owner can reset the owner');

        $hr = $this->hrUser();
        $this->enrol($hr);
        $this->flushSession();
        $this->signIn($hr);
        $this->clearLimits($hr);
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.' . ($i + 1)])->post(route('hra.two-factor.verify'), ['code' => '111111']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->post(route('hra.two-factor.verify'), ['code' => '111111']);
        $this->assertStringContainsString('Too many', session('errors')->first('code'));
    }
}
