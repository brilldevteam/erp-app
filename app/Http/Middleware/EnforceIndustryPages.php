<?php

namespace App\Http\Middleware;

use App\Services\Industry\Industry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a company out of pages that are not part of its industry (typed URL, old bookmark). Only page navigations are
 * checked (a normal browser load or an Inertia visit); background data calls (axios/fetch) are never blocked, so a form
 * on an allowed page keeps working. Companies with no industry limit ("general") are not checked at all.
 */
class EnforceIndustryPages
{
    public function handle(Request $request, Closure $next): Response
    {
        // decodedPath(): the router matches the decoded URL, so a percent-encoded path must not slip past the rules.
        $user = $request->user();
        $navigation = $request->isMethod('GET') && ($request->header('X-Inertia') || ! $request->ajax()) && ! $request->expectsJson();

        if ($user && $navigation && Industry::appliesTo($user)) {
            $shared = Industry::shared($user);
            if (($shared['apps'] !== null || $shared['hiddenPages'] !== []) && ! Industry::pageAllowed($shared, $request->decodedPath())) {
                return redirect()->route('dashboard')->with('error', __('This page is not part of your company setup. You can change it in Settings.'));
            }
        }

        return $next($request);
    }
}
