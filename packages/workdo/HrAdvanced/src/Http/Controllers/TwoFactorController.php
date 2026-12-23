<?php

namespace Workdo\HrAdvanced\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Inertia\Inertia;
use Workdo\HrAdvanced\Services\AuditLogger;
use Workdo\HrAdvanced\Services\Security\TwoFactorService;

/**
 * Two-step sign-in for HR Advanced (authenticator app). Contracts:
 *  setup     GET  hra.two-factor.setup      -> Inertia 'HrAdvanced/TwoFactor/Setup'  props: {qr_svg, secret, enabled, recovery_left, recovery_codes (flash, once)}
 *  confirm   POST hra.two-factor.confirm    body {code}; success -> same page with flash recovery_codes (shown once) and the session verified
 *  challenge GET  hra.two-factor.challenge  -> Inertia 'HrAdvanced/TwoFactor/Challenge'
 *  verify    POST hra.two-factor.verify     body {code} (6 digits or a recovery code); 5 wrong tries per minute per user and ip
 *  admin     GET  hra.two-factor.admin      -> Inertia 'HrAdvanced/TwoFactor/Admin'  (manage-hra-money-settings)
 *  settings  PUT  hra.two-factor.settings   body {required, roles, hours}
 *  reset     POST hra.two-factor.reset      body {user_id}
 */
class TwoFactorController extends HrAdvancedController
{
    public function __construct(private TwoFactorService $twoFactor)
    {
    }

    private function me(): User
    {
        return Auth::user();
    }

    /** Wrong codes are counted per user (not per IP, so rotating addresses does not help): 5 a minute, 10 in 15 minutes. */
    private function lockedFor(User $user): int
    {
        foreach (['m' => 5, 'q' => 10] as $slot => $max) {
            $key = 'hra-2fa-' . $slot . ':' . $user->id;
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return RateLimiter::availableIn($key);
            }
        }

        return 0;
    }

    private function failed(User $user): void
    {
        RateLimiter::hit('hra-2fa-m:' . $user->id, 60);
        if (RateLimiter::hit('hra-2fa-q:' . $user->id, 900) >= 10) {
            AuditLogger::record('hra_two_factor', 0, TwoFactorService::companyOf($user), null, ['two_factor_locked' => [null, $user->email . ' locked for 15 minutes']]);
        }
    }

    private function cleared(User $user): void
    {
        RateLimiter::clear('hra-2fa-m:' . $user->id);
        RateLimiter::clear('hra-2fa-q:' . $user->id);
    }

    public function setup()
    {
        $user = $this->me();
        $enabled = $this->twoFactor->isSetUp($user);
        // Already on: the page (recovery codes left) is only for a verified session. A just-confirmed session is verified.
        if ($enabled && !$this->twoFactor->isVerified($user)) {
            return redirect()->route('hra.two-factor.challenge');
        }
        $qr = null;
        $secret = null;
        if (!$enabled) {
            $row = $this->twoFactor->beginSetup($user);
            $qr = $this->twoFactor->qrSvg($this->twoFactor->otpauthUrl($user, $row));
            $secret = $row->secret;
        }

        return Inertia::render('HrAdvanced/TwoFactor/Setup', [
            'qr_svg' => $qr, 'secret' => $secret, 'enabled' => $enabled, 'recovery_left' => $enabled ? $this->twoFactor->recoveryLeft($user) : 0,
            'required' => $this->twoFactor->enforcedFor($user), 'verified' => $this->twoFactor->isVerified($user),
            'continue_url' => route('hra.dashboard'), 'recovery_codes' => session('recovery_codes'),
        ]);
    }

    public function confirm(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);
        $user = $this->me();
        if ($wait = $this->lockedFor($user)) {
            return back()->withErrors(['code' => __('Too many attempts. Try again in :s seconds.', ['s' => $wait])]);
        }
        $codes = $this->twoFactor->confirm($user, $data['code']);
        if ($codes === null) {
            $this->failed($user);

            return back()->withErrors(['code' => __('The code is not correct.')]);
        }
        $this->cleared($user);
        $this->twoFactor->markVerified();

        return redirect()->route('hra.two-factor.setup')->with('success', __('Two-step verification is on.'))->with('recovery_codes', $codes);
    }

    public function challenge()
    {
        $user = $this->me();
        if (!$this->twoFactor->isSetUp($user)) {
            return redirect()->route('hra.two-factor.setup');
        }

        return Inertia::render('HrAdvanced/TwoFactor/Challenge', ['already' => $this->twoFactor->isVerified($user), 'continue_url' => route('hra.dashboard')]);
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:30']]);
        $user = $this->me();
        if ($wait = $this->lockedFor($user)) {
            return back()->withErrors(['code' => __('Too many attempts. Try again in :s seconds.', ['s' => $wait])]);
        }
        if (!$this->twoFactor->verify($user, $data['code'])) {
            $this->failed($user);

            return back()->withErrors(['code' => __('The code is not correct.')]);
        }
        $this->cleared($user);
        $this->twoFactor->markVerified();
        $intended = session()->pull('hra_two_factor_intended');
        $url = is_string($intended) && str_starts_with($intended, url('/hr-advanced')) ? $intended : route('hra.dashboard');

        return redirect()->to($url);
    }

    public function admin()
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $cid = $this->cid();

        return Inertia::render('HrAdvanced/TwoFactor/Admin', [
            'settings' => [
                'required' => $this->twoFactor->required($cid), 'roles' => implode(', ', $this->twoFactor->roles($cid)), 'hours' => $this->twoFactor->sessionHours($cid),
            ],
            'users' => $this->twoFactor->enforcedUsers($cid),
            'role_names' => $this->twoFactor->companyRoleNames($cid),
        ]);
    }

    public function settings(Request $request)
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $data = $request->validate(['required' => ['required', 'boolean'], 'roles' => ['nullable', 'string', 'max:500'], 'hours' => ['required', 'integer', 'min:1', 'max:72']]);
        $cid = $this->cid();
        $before = ['required' => $this->twoFactor->required($cid) ? '1' : '0', 'roles' => implode(', ', $this->twoFactor->roles($cid)), 'hours' => (string) $this->twoFactor->sessionHours($cid)];
        $this->twoFactor->saveSettings($cid, $data, Auth::id());
        $after = ['required' => $this->twoFactor->required($cid) ? '1' : '0', 'roles' => implode(', ', $this->twoFactor->roles($cid)), 'hours' => (string) $this->twoFactor->sessionHours($cid)];
        $changes = [];
        foreach ($after as $k => $v) {
            if ($v !== $before[$k]) {
                $changes['two_factor_' . $k] = [$before[$k], $v];
            }
        }
        if ($changes) {
            AuditLogger::record('hra_two_factor_settings', 0, $cid, null, $changes);
        }

        return back()->with('success', __('Saved.'));
    }

    public function reset(Request $request)
    {
        if (!$this->can('manage-hra-money-settings')) {
            return $this->denied();
        }
        $data = $request->validate(['user_id' => ['required', 'integer']]);
        $cid = $this->cid();
        $target = User::query()->where('id', $data['user_id'])->where(fn ($q) => $q->where('created_by', $cid)->orWhere('id', $cid))->firstOrFail();
        if ($target->id === $cid && Auth::id() !== $cid) {
            return back()->with('error', __('Only the company owner can reset the owner.'));
        }
        $this->twoFactor->reset($cid, $target, Auth::user());
        if ($target->id === Auth::id()) {
            $this->twoFactor->forget();
        }

        return back()->with('success', __('Two-step verification was reset. :name sets it up again at the next visit.', ['name' => $target->name]));
    }
}
