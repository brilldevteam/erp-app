<?php

namespace App\Support;

use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Server lock for the PROVISIONAL finance features. See config/provisional.php.
 *
 * Every switch of these features is read through on(), so a company setting left at "on" (or written straight
 * into the database) does nothing while the server lock is closed. refuseSwitchOn() stops a request from turning
 * a switch on; turning a switch off is always allowed.
 */
class ProvisionalFeatures
{
    public static function allowed(): bool
    {
        return (bool) config('provisional.finance', false);
    }

    public static function on(string $key, int|string|null $company = null): bool
    {
        return self::allowed() && company_setting($key, $company ?? creatorId()) === 'on';
    }

    public static function lockedMessage(): string
    {
        return __('Provisional finance features are locked on this server until the accounts team has approved them.');
    }

    /** Stops the request (back with an error) when it would switch a provisional feature on while the server lock is closed. */
    public static function refuseSwitchOn(bool ...$turningOn): void
    {
        if (!self::allowed() && in_array(true, $turningOn, true)) {
            throw new HttpResponseException(back()->with('error', self::lockedMessage()));
        }
    }
}
