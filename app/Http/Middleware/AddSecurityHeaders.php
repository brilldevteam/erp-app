<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Security headers (security update, 2nd audit item 4).
 * - nosniff and a referrer policy on every response.
 * - X-Frame-Options SAMEORIGIN on signed-in pages only, so the app cannot be framed by another site (clickjacking).
 *   Public pages (booking, appointment, landing) are left frameable because customers may embed them.
 * - HSTS only over HTTPS, so a plain-HTTP local copy is never pinned.
 */
class AddSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $headers = $response->headers;

        $headers->set('X-Content-Type-Options', 'nosniff');
        if (!$headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        if ($request->user() && !$headers->has('X-Frame-Options')) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', 'max-age=31536000');
        }

        return $response;
    }
}
