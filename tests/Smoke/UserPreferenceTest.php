<?php

namespace Tests\Smoke;

use App\Models\User;
use App\Services\AuthSessionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/** Header Appearance panel and sidebar Active status: each user saves only their own choices. */
class UserPreferenceTest extends TestCase
{
    use DatabaseTransactions;

    private function login(): User
    {
        $user = User::where('type', 'company')->orderBy('id')->firstOrFail();
        $this->actingAs($user)->withSession([AuthSessionService::SESSION_KEY => max(1, (int) ($user->security_version ?? 1))]);

        return $user;
    }

    public function test_appearance_choices_merge_and_reject_unknown_values(): void
    {
        $user = $this->login();
        $user->forceFill(['ui_preferences' => null])->save();

        $this->postJson(route('me.appearance'), ['themeMode' => 'dark'])->assertOk();
        $this->postJson(route('me.appearance'), ['themeColor' => 'purple', 'toastPosition' => 'bottom-right'])->assertOk();
        $this->assertSame(['themeMode' => 'dark', 'themeColor' => 'purple', 'toastPosition' => 'bottom-right'], $user->fresh()->ui_preferences);

        $this->postJson(route('me.appearance'), ['themeMode' => 'neon'])->assertStatus(422);
        $this->postJson(route('me.appearance'), ['sidebarStyle' => 'gradient', 'density' => 'compact'])->assertOk();
        $this->assertArrayNotHasKey('density', $user->fresh()->ui_preferences);
    }

    public function test_active_status_saves_for_the_signed_in_user_only(): void
    {
        $user = $this->login();
        $other = User::where('id', '!=', $user->id)->orderBy('id')->firstOrFail();
        $otherStatus = $other->presence_status;
        $oldFlag = $user->active_status;

        $this->postJson(route('me.active-status'), ['status' => 'busy', 'user_id' => $other->id])->assertOk();
        $this->assertSame('busy', $user->fresh()->presence_status);
        $this->assertSame($otherStatus, $other->fresh()->presence_status);
        $this->assertEquals($oldFlag, $user->fresh()->active_status, 'the older online flag column is untouched');

        $this->postJson(route('me.active-status'), ['status' => 'sleeping'])->assertStatus(422);
    }

    public function test_guests_cannot_save(): void
    {
        $this->postJson(route('me.appearance'), ['themeMode' => 'dark'])->assertStatus(401);
        $this->postJson(route('me.active-status'), ['status' => 'away'])->assertStatus(401);
        $this->deleteJson(route('me.appearance.reset'))->assertStatus(401);
    }

    public function test_reset_to_defaults_clears_only_the_signed_in_users_choices(): void
    {
        $user = $this->login();
        $user->forceFill(['ui_preferences' => ['themeMode' => 'dark', 'sidebarVariant' => 'floating']])->save();

        $this->deleteJson(route('me.appearance.reset'))->assertOk();
        $this->assertNull($user->fresh()->ui_preferences);

        $this->postJson(route('me.appearance'), ['themeColor' => 'blue'])->assertOk();
        $this->assertSame(['themeColor' => 'blue'], $user->fresh()->ui_preferences);
        $user->forceFill(['ui_preferences' => null])->save();
    }
}
