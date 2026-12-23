<?php

namespace Workdo\HrAdvanced\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;
use Workdo\HrAdvanced\Services\Security\TwoFactorService;

/**
 * Pushed onto the "web" group by the service provider, so no HR Advanced route can be forgotten. It only acts on /hr-advanced/* and
 * only for users whose role is in the company's two-step list (TwoFactorService::enforcedFor). Everyone else passes untouched.
 * Only the set-up, confirm, challenge and verify routes are exempt (the controller itself refuses set-up once it is on and the session is not verified);
 * the admin, settings and reset routes need a verified session like every other page.
 * Not set up -> set-up page; set up but not verified in this session (or the session is older than the company's hours) -> code page.
 */
class EnforceHrTwoFactor
{
    public function __construct(private TwoFactorService $twoFactor)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->is('hr-advanced', 'hr-advanced/*') || $request->routeIs('hra.two-factor.setup', 'hra.two-factor.confirm', 'hra.two-factor.challenge', 'hra.two-factor.verify')) {
            return $next($request);
        }
        $user = Auth::user();
        static $hasTable = null;
        $hasTable ??= Schema::hasTable('hra_two_factor');
        if (!$user || !$hasTable || !$this->twoFactor->enforcedFor($user)) {
            return $next($request);
        }
        if ($this->twoFactor->isSetUp($user) && $this->twoFactor->isVerified($user)) {
            return $next($request);
        }

        $target = $this->twoFactor->isSetUp($user) ? route('hra.two-factor.challenge') : route('hra.two-factor.setup');
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => __('Two-step verification is required.'), 'redirect' => $target], 423);
        }
        if ($request->isMethod('GET')) {
            session(['hra_two_factor_intended' => $request->fullUrl()]);
        }

        return redirect()->to($target, 303);
    }
}
