<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession as BaseStartSession;

/**
 * Laravel's session middleware, with a stricter idea of "the previous page".
 *
 * redirect()->back() falls back to the last URL stored in the session when the
 * browser sends no Referer (a typed address, a bookmark, a refresh). Laravel stores
 * every plain GET there, so after a page loads its avatar image (/media-file) or
 * language file (/translations/xx), "back" pointed at that image or JSON: someone
 * opening a page they may not see got a blank picture instead of "Permission denied".
 *
 * Only real page loads are kept now:
 * - requests the browser marks as something other than a page (Sec-Fetch-Dest:
 *   image, empty for fetch, script, style...) are skipped;
 * - responses that are themselves redirects are skipped, so two blocked pages can
 *   never send the person back and forth between each other.
 * Requests without the Sec-Fetch-Dest header (tests, older clients) behave as before.
 */
class StartSession extends BaseStartSession
{
    private const SKIP_PREVIOUS_URL = '_skip_previous_url';

    private const PAGE_DESTINATIONS = ['document', 'iframe', 'frame'];

    protected function handleStatefulRequest(Request $request, $session, Closure $next)
    {
        return parent::handleStatefulRequest($request, $session, function ($request) use ($next) {
            $response = $next($request);

            if (method_exists($response, 'isRedirection') && $response->isRedirection()) {
                $request->attributes->set(self::SKIP_PREVIOUS_URL, true);
            }

            return $response;
        });
    }

    protected function storeCurrentUrl(Request $request, $session)
    {
        if ($request->attributes->get(self::SKIP_PREVIOUS_URL)) {
            return;
        }

        $destination = strtolower((string) $request->headers->get('Sec-Fetch-Dest', ''));
        if ($destination !== '' && ! in_array($destination, self::PAGE_DESTINATIONS, true)) {
            return;
        }

        parent::storeCurrentUrl($request, $session);
    }
}
