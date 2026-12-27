<?php

namespace Workdo\HrAdvanced\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Workdo\HrAdvanced\Services\Documents\ScanVault;
use Workdo\HrAdvanced\Services\Documents\ScanVaultException;

/**
 * Encrypts the HR Advanced files that were stored before encryption at rest existed (and re-keys files after a key change).
 * New files are always written encrypted, so this is run once after installing, and again only after a key change.
 */
class ScansEncryptCommand extends Command
{
    protected $signature = 'hra:scans-encrypt {--dry-run : Only count, change nothing} {--verify : Also open every encrypted file to prove the key still works} {--rekey : Re-encrypt files that were opened with a previous key}';

    protected $description = 'Encrypt stored HR scans, attachments, signatures and archived PDFs that are still plain, and verify or re-key encrypted ones';

    public function handle(ScanVault $vault): int
    {
        $dry = (bool) $this->option('dry-run');
        $disk = Storage::disk(ScanVault::DISK);
        $count = ['encrypted_now' => 0, 'already' => 0, 'rekeyed' => 0, 'failed' => 0];
        $failed = [];

        foreach ($disk->allFiles('hr-advanced') as $path) {
            if (str_ends_with($path, '.hra-tmp')) {
                continue;
            }
            try {
                $bytes = (string) $disk->get($path);
                if (!ScanVault::isEncrypted($bytes)) {
                    if (!$dry) {
                        $this->write($disk->path($path), $vault->encrypt($bytes), $bytes, $vault);
                    }
                    $count['encrypted_now']++;
                    continue;
                }
                $count['already']++;
                if ($this->option('verify') || $this->option('rekey')) {
                    [$plain, $keyIndex] = $vault->decrypt($bytes);
                    if ($keyIndex > 0 && $this->option('rekey')) {
                        if (!$dry) {
                            $this->write($disk->path($path), $vault->encrypt($plain), $plain, $vault);
                        }
                        $count['rekeyed']++;
                    }
                }
            } catch (\Throwable $e) {
                $count['failed']++;
                $failed[] = $path . ' (' . ($e instanceof ScanVaultException ? $e->getMessage() : 'unreadable') . ')';
            }
        }

        $this->info(($dry ? '[dry run] ' : '') . "Encrypted now: {$count['encrypted_now']}, already encrypted: {$count['already']}, re-keyed: {$count['rekeyed']}, failed: {$count['failed']}");
        foreach ($failed as $line) {
            $this->error($line);
        }

        return $count['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Writes next to the file, proves the copy opens and equals the original, then swaps it in. */
    private function write(string $absolute, string $encrypted, string $plain, ScanVault $vault): void
    {
        $tmp = $absolute . '.hra-tmp';
        if (file_put_contents($tmp, $encrypted) === false) {
            throw new ScanVaultException('could not write');
        }
        try {
            if ($vault->decrypt((string) file_get_contents($tmp))[0] !== $plain) {
                throw new ScanVaultException('check failed');
            }
            rename($tmp, $absolute);
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
