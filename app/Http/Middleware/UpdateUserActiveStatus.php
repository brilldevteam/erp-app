<?php

namespace App\Http\Middleware;

use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

class UpdateUserActiveStatus
{
    public function handle(Request $request, Closure $next)
    {
        if ($this->isInstalled() && Auth::check()) {
            $user = Auth::user();
            $onlineKey = "user_online_{$user->id}";

            // Write at most once a minute per user instead of on every request
            $isStale = !$user->active_status
                || empty($user->last_seen_at)
                || Carbon::parse($user->last_seen_at)->lt(now()->subMinute())
                || !Cache::has($onlineKey);

            if ($isStale) {
                $user->update(['active_status' => 1, 'last_seen_at' => now()]);

                // Cache user as online for 5 minutes
                Cache::put($onlineKey, true, now()->addMinutes(5));
            }
        }

        return $next($request);
    }

    private function isInstalled(): bool
    {
        return File::exists(storage_path('installed'));
    }
}
