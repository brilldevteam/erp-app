<?php

namespace Workdo\HrAdvanced\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;
use Workdo\HrAdvanced\Models\HrPushSubscription;

/**
 * Push notification copy of an in-app alert, sent to the devices (browsers, phones) a user switched push on for. Called from
 * EmailDelivery::notify, so every alert that can be e-mailed can also be pushed, to the same user.
 *
 * Rules: never throws and never blocks the alert (short timeout, everything inside try/catch); sends nothing unless HR switched push on for
 * the company and for that kind (NotificationSettings); the text is the same short text as the e-mail (title, employee name and number, item,
 * date, link: no document numbers, QID, passport, salary, loan amounts, medical or sick-leave comments); the language is the recipient's;
 * devices that are gone (410/404) are removed and a device that keeps failing is dropped after 5 failures.
 */
class PushDelivery
{
    public const MAX_FAILURES = 5;

    /** Tests replace the real sender: fn(HrPushSubscription $device, string $payloadJson): array{ok: bool, expired?: bool}. */
    public static ?\Closure $sender = null;

    private static array $logged = [];

    /** True when the push library is installed on this server. */
    public static function available(): bool
    {
        return class_exists(WebPush::class);
    }

    /** Pushes one alert to every device of the user, when push is enabled for the company and the kind. @return int devices handed on */
    public static function notify(int $companyId, string $kind, ?int $userId, array $facts = []): int
    {
        try {
            if (!$userId || !isset(EmailDelivery::TITLES[$kind]) || !NotificationSettings::pushKindEnabled($companyId, $kind)) {
                return 0;
            }
            $user = User::where(fn ($q) => $q->where('id', $companyId)->orWhere('created_by', $companyId))->where('is_disable', 0)->find($userId);
            if (!$user) {
                return 0;
            }

            return self::deliver($companyId, $user, self::content($companyId, $user, $kind, $facts));
        } catch (Throwable $e) {
            self::logOnce('error:' . $companyId, 'HR Advanced push failed: ' . $e::class);

            return 0;
        }
    }

    /** Test push to the signed-in user's own devices (ignores the switches, so a user can check the set-up). @return string sent|no_device|not_configured|failed */
    public static function sendTest(int $companyId, User $user): string
    {
        try {
            if ((!self::available() && !self::$sender) || !NotificationSettings::pushEnabled($companyId)) {
                return 'not_configured';
            }
            $ar = self::isArabic($user);
            $count = self::deliver($companyId, $user, [
                'title' => $ar ? 'إشعار تجريبي من الموارد البشرية المتقدمة' : 'HR Advanced test notification',
                'body' => $ar ? 'إذا ظهر لك هذا الإشعار فإن الإشعارات تعمل على هذا الجهاز.' : 'If you can see this, notifications work on this device.',
                'url' => self::path(route('hra.alerts.index')), 'tag' => 'hra-test', 'lang' => $ar ? 'ar' : 'en', 'dir' => $ar ? 'rtl' : 'ltr',
            ]);

            return $count > 0 ? 'sent' : (HrPushSubscription::forCompany($companyId)->where('user_id', $user->id)->exists() ? 'failed' : 'no_device');
        } catch (Throwable $e) {
            self::logOnce('test:' . $companyId, 'HR Advanced push test failed: ' . $e::class);

            return 'failed';
        }
    }

    /** A device address is accepted only when it is https on the standard port and its host is one of the configured push services. */
    public static function endpointAllowed(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (!$parts || strtolower((string) ($parts['scheme'] ?? '')) !== 'https' || isset($parts['user']) || isset($parts['pass'])
            || (isset($parts['port']) && (int) $parts['port'] !== 443) || empty($parts['host']) || strlen($endpoint) > 1500) {
            return false;
        }
        $host = strtolower((string) $parts['host']);
        foreach ((array) config('hr-advanced.push_allowed_hosts', []) as $allowed) {
            $allowed = strtolower(trim((string) $allowed));
            if ($allowed !== '' && ($host === $allowed || str_ends_with($host, '.' . $allowed))) {
                return true;
            }
        }

        return false;
    }

    /** @return int devices the message was accepted for */
    private static function deliver(int $companyId, User $user, array $payload): int
    {
        $devices = HrPushSubscription::forCompany($companyId)->where('user_id', $user->id)->get();
        if ($devices->isEmpty()) {
            return 0;
        }
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $ok = 0;
        if (self::$sender) {
            foreach ($devices as $device) {
                $ok += self::record($device, (array) (self::$sender)($device, $json)) ? 1 : 0;
            }

            return $ok;
        }
        if (!self::available() || !($keys = PushKeys::forCompany($companyId))) {
            self::logOnce('config:' . $companyId, 'HR Advanced push is switched on but the push library or keys are not available; pushes are skipped.');

            return 0;
        }
        $webPush = self::makeWebPush($keys);
        $byEndpoint = [];
        foreach ($devices as $device) {
            if (!self::endpointAllowed((string) $device->endpoint)) {
                $device->delete();
                continue;
            }
            $byEndpoint[(string) $device->endpoint] = $device;
            $webPush->queueNotification(Subscription::create(['endpoint' => (string) $device->endpoint, 'publicKey' => $device->p256dh, 'authToken' => $device->auth, 'contentEncoding' => 'aes128gcm']), $json);
        }
        foreach ($webPush->flush() as $report) {
            $device = $byEndpoint[$report->getEndpoint()] ?? null;
            if ($device) {
                $ok += self::record($device, ['ok' => $report->isSuccess(), 'expired' => $report->isSubscriptionExpired()]) ? 1 : 0;
            }
        }

        return $ok;
    }

    /** Updates the device after an attempt. @return bool true when the push was accepted */
    /** The sender: no redirects are followed (an allowed push host can never make this server fetch another address) and a short timeout. */
    private static function makeWebPush(array $keys): WebPush
    {
        return new WebPush(
            ['VAPID' => ['subject' => PushKeys::subject(), 'publicKey' => $keys['public'], 'privateKey' => $keys['private']]],
            ['TTL' => 86400, 'urgency' => 'normal'],
            new \GuzzleHttp\Client(['timeout' => 6, 'connect_timeout' => 4, 'allow_redirects' => false, 'http_errors' => false])
        );
    }

    private static function record(HrPushSubscription $device, array $result): bool
    {
        if (!empty($result['ok'])) {
            $device->forceFill(['failures' => 0, 'last_success_at' => now()])->save();

            return true;
        }
        if (!empty($result['expired']) || $device->failures + 1 >= self::MAX_FAILURES) {
            $device->delete();
        } else {
            $device->forceFill(['failures' => $device->failures + 1])->save();
        }

        return false;
    }

    private static function content(int $companyId, User $user, string $kind, array $facts): array
    {
        $ar = self::isArabic($user);
        [$en, $arTitle] = EmailDelivery::TITLES[$kind];
        $parts = array_filter([
            EmailDelivery::employeeLabel($companyId, $facts['employee_id'] ?? null),
            $facts['number'] ?? null,
            $ar ? ($facts['detail_ar'] ?? ($facts['detail_en'] ?? null)) : ($facts['detail_en'] ?? null),
        ], fn ($v) => $v !== null && $v !== '');

        return [
            'title' => $ar ? $arTitle : $en, 'body' => mb_substr(implode(' - ', $parts), 0, 180),
            'url' => self::path($facts['link'] ?? route('hra.alerts.index')), 'tag' => $kind, 'lang' => $ar ? 'ar' : 'en', 'dir' => $ar ? 'rtl' : 'ltr',
        ];
    }

    private static function isArabic(User $user): bool
    {
        return strtolower(substr((string) ($user->lang ?? ''), 0, 2)) === 'ar';
    }

    /** Only a path on this site goes into a notification (the service worker opens it); anything else becomes the alerts page. */
    private static function path(string $url): string
    {
        $parts = parse_url($url) ?: [];
        $own = [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHost()];
        if (!empty($parts['host']) && !in_array(strtolower((string) $parts['host']), array_map(fn ($h) => strtolower((string) $h), $own), true)) {
            return '/hr-advanced/alerts';
        }
        $path = (string) ($parts['path'] ?? '/hr-advanced/alerts');

        return $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    private static function logOnce(string $key, string $message): void
    {
        if (isset(self::$logged[$key])) {
            return;
        }
        self::$logged[$key] = true;
        try {
            Log::warning($message);
        } catch (Throwable) {
        }
    }
}
