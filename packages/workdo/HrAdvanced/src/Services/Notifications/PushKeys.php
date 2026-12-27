<?php

namespace Workdo\HrAdvanced\Services\Notifications;

use Illuminate\Support\Facades\Crypt;
use Minishlink\WebPush\VAPID;
use Workdo\HrAdvanced\Models\HrSetting;

/**
 * The VAPID key pair that identifies the company's server to the browsers' push services. It is created automatically the first time it is
 * needed and kept in hra_settings (the private key encrypted with the app key), so nothing has to be configured in .env.
 * Devices are subscribed to the public key: if the pair is ever replaced, users switch push on again on their devices.
 */
class PushKeys
{
    public const KEY = 'push_vapid';

    /** @return array{public: string, private: string}|null null when the pair cannot be created or read */
    public static function forCompany(int $companyId): ?array
    {
        try {
            return self::read($companyId) ?? self::create($companyId);
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function read(int $companyId): ?array
    {
        $raw = HrSetting::get($companyId, self::KEY);
        if (!$raw) {
            return null;
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || empty($data['public']) || empty($data['private'])) {
            return null;
        }

        return ['public' => (string) $data['public'], 'private' => Crypt::decryptString((string) $data['private'])];
    }

    private static function create(int $companyId): array
    {
        $pair = self::makePair();
        $value = json_encode(['public' => $pair['publicKey'], 'private' => Crypt::encryptString($pair['privateKey'])]);
        try {
            HrSetting::createForCompany($companyId, ['key' => self::KEY, 'value' => $value, 'is_confirmed' => true], $companyId);

            return ['public' => $pair['publicKey'], 'private' => $pair['privateKey']];
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Another request created the pair at the same moment: use that one.
            return self::read($companyId) ?? throw new \RuntimeException('Push keys could not be read.');
        }
    }

    /** The subject push services may use to contact the server owner: the site address when it is https, else a mail address. */
    /** A VAPID pair (P-256). On Windows PHP has no OpenSSL config by default and the library cannot make the key, so the config shipped with PHP is used then. */
    private static function makePair(): array
    {
        try {
            return VAPID::createVapidKeys();
        } catch (\Throwable $e) {
            $file = dirname(PHP_BINARY) . DIRECTORY_SEPARATOR . 'extras' . DIRECTORY_SEPARATOR . 'ssl' . DIRECTORY_SEPARATOR . 'openssl.cnf';
            $key = is_file($file) ? openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC, 'config' => $file]) : false;
            $ec = $key ? (openssl_pkey_get_details($key)['ec'] ?? null) : null;
            if (!$ec) {
                throw $e;
            }
            $b64 = fn (string $raw) => rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');

            return [
                'publicKey' => $b64("\x04" . str_pad($ec['x'], 32, "\0", STR_PAD_LEFT) . str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)),
                'privateKey' => $b64(str_pad($ec['d'], 32, "\0", STR_PAD_LEFT)),
            ];
        }
    }

    public static function subject(): string
    {
        $url = (string) config('app.url');
        if (str_starts_with($url, 'https://')) {
            return $url;
        }
        $from = (string) config('mail.from.address');

        return 'mailto:' . (filter_var($from, FILTER_VALIDATE_EMAIL) ? $from : 'admin@example.com');
    }
}
