<?php

namespace Workdo\HrAdvanced\Services\Documents;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Every scan, attachment, signature image and archived PDF of HR Advanced goes through this class, so the files on disk are
 * encrypted at rest (AES-256-GCM; a fresh 256-bit key per file, derived from the master key with HKDF and a random salt).
 *
 * File layout: "HRAENC01" (8 bytes) + salt (16) + iv (12) + tag (16) + ciphertext. The tag authenticates the whole file, so a file
 * that was changed on disk is refused instead of being served.
 *
 * Reading is transparent: a file without the header is a legacy plain file and is returned as it is, until `hra:scans-encrypt`
 * has converted it. Writing always encrypts.
 */
class ScanVault
{
    public const MAGIC = "HRAENC01";
    public const DISK = 'local';
    private const SALT = 16;
    private const IV = 12;
    private const TAG = 16;

    // ------------------------------------------------------------------ files

    public function put(string $path, string $bytes): void
    {
        Storage::disk(self::DISK)->put($path, $this->encrypt($bytes));
    }

    /** Stores an uploaded file encrypted; same return value as UploadedFile::store / storeAs (the path on the private disk). */
    public function store(UploadedFile $file, string $directory, ?string $name = null): string
    {
        $bytes = file_get_contents($file->getRealPath());
        if ($bytes === false) {
            throw new ScanVaultException(__('The uploaded file could not be read.'));
        }
        $path = trim($directory, '/') . '/' . ($name ?? $file->hashName());
        $this->put($path, $bytes);

        return $path;
    }

    /** The plain bytes of a stored file. A legacy plain file is returned unchanged. @throws ScanVaultException */
    public function get(string $path): string
    {
        $bytes = Storage::disk(self::DISK)->get($path);
        if (!is_string($bytes)) {
            throw new ScanVaultException(__('The stored file could not be read.'));
        }

        return self::isEncrypted($bytes) ? $this->decrypt($bytes)[0] : $bytes;
    }

    public function exists(string $path): bool
    {
        return Storage::disk(self::DISK)->exists($path);
    }

    public function delete(string $path): void
    {
        Storage::disk(self::DISK)->delete($path);
    }

    /** @return 'encrypted'|'plain'|'missing' */
    public function status(string $path): string
    {
        $disk = Storage::disk(self::DISK);
        if (!$disk->exists($path)) {
            return 'missing';
        }
        $head = '';
        $stream = $disk->readStream($path);
        if (is_resource($stream)) {
            $head = (string) fread($stream, strlen(self::MAGIC));
            fclose($stream);
        }

        return $head === self::MAGIC ? 'encrypted' : 'plain';
    }

    /**
     * Gives $fn the absolute path of a short-lived plain copy (for libraries that need a real file, such as the PDF stamper) and removes the
     * copy afterwards, also when $fn throws.
     */
    public function withPlainFile(string $path, callable $fn): mixed
    {
        $tmp = tempnam(sys_get_temp_dir(), 'hra');
        if ($tmp === false) {
            throw new ScanVaultException(__('The stored file could not be read.'));
        }
        try {
            file_put_contents($tmp, $this->get($path));

            return $fn($tmp);
        } finally {
            @unlink($tmp);
        }
    }

    /** A plain copy as an upload object (for code that re-stores the file); the copy is removed when the request ends. */
    public function plainUpload(string $path, string $originalName, ?string $mime): UploadedFile
    {
        $tmp = tempnam(sys_get_temp_dir(), 'hra');
        file_put_contents($tmp, $this->get($path));
        register_shutdown_function(static fn () => @unlink($tmp));

        return new UploadedFile($tmp, $originalName, $mime, null, true);
    }

    // ------------------------------------------------------------------ crypto

    public static function isEncrypted(string $bytes): bool
    {
        return strncmp($bytes, self::MAGIC, strlen(self::MAGIC)) === 0;
    }

    public function encrypt(string $plain): string
    {
        $salt = random_bytes(self::SALT);
        $iv = random_bytes(self::IV);
        $tag = '';
        $cipher = openssl_encrypt($plain, 'aes-256-gcm', $this->fileKey($this->keys()[0], $salt), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC, self::TAG);
        if ($cipher === false || strlen($tag) !== self::TAG) {
            throw new ScanVaultException(__('The file could not be encrypted.'));
        }

        return self::MAGIC . $salt . $iv . $tag . $cipher;
    }

    /**
     * @return array{0: string, 1: int} the plain bytes and the position of the key that opened the file (0 = current key)
     * @throws ScanVaultException
     */
    public function decrypt(string $blob): array
    {
        $header = strlen(self::MAGIC) + self::SALT + self::IV + self::TAG;
        if (!self::isEncrypted($blob) || strlen($blob) < $header) {
            throw new ScanVaultException(__('The stored file is damaged.'));
        }
        $salt = substr($blob, 8, self::SALT);
        $iv = substr($blob, 8 + self::SALT, self::IV);
        $tag = substr($blob, 8 + self::SALT + self::IV, self::TAG);
        $cipher = substr($blob, $header);
        foreach ($this->keys() as $index => $master) {
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $this->fileKey($master, $salt), OPENSSL_RAW_DATA, $iv, $tag, self::MAGIC);
            if ($plain !== false) {
                return [$plain, $index];
            }
        }

        throw new ScanVaultException(__('This file cannot be decrypted. The encryption key may have changed, or the file was altered.'));
    }

    private function fileKey(string $master, string $salt): string
    {
        return hash_hkdf('sha256', $master, 32, 'hra-scan-file-v1', $salt);
    }

    /** @return list<string> 32-byte master keys: the current one first, then the previous ones (for reading and re-keying). */
    private function keys(): array
    {
        $keys = [];
        $current = trim((string) config('hr-advanced.scan_key'));
        $keys[] = $current !== '' ? $this->parseKey($current) : $this->appKey();
        foreach (array_filter(array_map('trim', explode(',', (string) config('hr-advanced.scan_previous_keys')))) as $old) {
            $keys[] = strtolower($old) === 'app' ? $this->appKey() : $this->parseKey($old);
        }

        return $keys;
    }

    private function appKey(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $key = (string) base64_decode(substr($key, 7), true);
        }
        if ($key === '') {
            throw new ScanVaultException(__('No encryption key is configured.'));
        }

        return hash_hkdf('sha256', $key, 32, 'hra-scans-v1');
    }

    private function parseKey(string $value): string
    {
        if (str_starts_with($value, 'base64:')) {
            $raw = base64_decode(substr($value, 7), true);
            if ($raw !== false && strlen($raw) === 32) {
                return $raw;
            }
        }

        return hash('sha256', $value, true);
    }
}
