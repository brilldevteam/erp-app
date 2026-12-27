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

    /**
     * Whether the server lets this one switch be used: the global lock is open, or the key is on the per-feature
     * allow-list (config provisional.allow). allowed() without a key keeps meaning "global lock open" only.
     */
    public static function keyAllowed(string $key): bool
    {
        return self::allowed() || in_array($key, (array) config('provisional.allow', []), true);
    }

    public static function on(string $key, int|string|null $company = null): bool
    {
        return self::keyAllowed($key) && company_setting($key, $company ?? creatorId()) === 'on';
    }

    /** The separate server lock for the finance emails (config provisional.email). */
    public static function emailAllowed(): bool
    {
        return (bool) config('provisional.email', false);
    }

    /** A finance email switch: on only while the email server lock is open AND the company setting is "on". */
    public static function emailOn(string $key, int|string|null $company = null): bool
    {
        return self::emailAllowed() && company_setting($key, $company ?? creatorId()) === 'on';
    }

    public static function emailLockedMessage(): string
    {
        return __('Finance emails are locked on this server until they have been approved.');
    }

    /** Stops the request when it would switch a finance email on while the email server lock is closed. */
    public static function refuseEmailSwitchOn(bool $turningOn): void
    {
        if (!self::emailAllowed() && $turningOn) {
            throw new HttpResponseException(back()->with('error', self::emailLockedMessage()));
        }
    }

    public static function lockedMessage(): string
    {
        return __('Provisional finance features are locked on this server until the accounts team has approved them.');
    }

    /** Like refuseSwitchOn(), for one switch that may be unlocked on its own by the allow-list. */
    public static function refuseKeySwitchOn(string $key, bool $turningOn): void
    {
        if ($turningOn && !self::keyAllowed($key)) {
            throw new HttpResponseException(back()->with('error', self::lockedMessage()));
        }
    }

    /** Stops the request (back with an error) when it would switch a provisional feature on while the server lock is closed. */
    public static function refuseSwitchOn(bool ...$turningOn): void
    {
        if (!self::allowed() && in_array(true, $turningOn, true)) {
            throw new HttpResponseException(back()->with('error', self::lockedMessage()));
        }
    }
}
