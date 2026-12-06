<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

/**
 * Caches merged translation arrays as PHP files, so the ~300 package JSON files are not
 * read and decoded on every request (OPcache keeps the compiled array in memory).
 *
 * The cache file name contains a signature of every source file (path, mtime, size), so
 * adding, removing or editing a language file automatically builds a new cache file.
 */
class TranslationCache
{
    public static function remember(string $name, array $files, callable $build): array
    {
        $signature = '';
        foreach ($files as $file) {
            $signature .= $file . '|' . (is_file($file) ? filemtime($file) . '|' . filesize($file) : '-') . "\n";
        }

        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $name);
        $dir = storage_path('framework/cache/translations');
        $path = $dir . '/' . $name . '-' . md5($signature) . '.php';

        if (is_file($path)) {
            $data = include $path;
            if (is_array($data)) {
                return $data;
            }
        }

        $data = $build();
        self::write($dir, $name, $path, $data);

        return $data;
    }

    private static function write(string $dir, string $name, string $path, array $data): void
    {
        try {
            // Writable for both the web server user and CLI (artisan) user, whichever creates it first
            if (!is_dir($dir) && @mkdir($dir, 0777, true)) {
                @chmod($dir, 0777);
            }

            // Remove cache files built from older versions of the language files
            foreach (glob($dir . '/' . $name . '-*.php') ?: [] as $old) {
                @unlink($old);
            }

            // Write to a temp file first so other requests never include a half-written file
            $tmp = $path . '.' . uniqid('', true) . '.tmp';
            if (file_put_contents($tmp, '<?php return ' . var_export($data, true) . ';' . PHP_EOL) !== false) {
                rename($tmp, $path);
            }
        } catch (\Throwable $e) {
            Log::warning('Translation cache could not be written: ' . $e->getMessage());
        }
    }
}
