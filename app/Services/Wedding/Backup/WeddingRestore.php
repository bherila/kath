<?php

namespace App\Services\Wedding\Backup;

use Carbon\CarbonImmutable;

/**
 * Copies files back from the backup. It never writes over a file that exists
 * in the originals bucket; there is no option to.
 */
class WeddingRestore
{
    /**
     * Verified copies of the originals under a prefix, by original key. A
     * whole key followed by a slash finds just that file.
     *
     * @return array<string, array<string, int>> size by copy id
     */
    public function copiesUnder(string $prefix = ''): array
    {
        $copies = [];
        foreach (array_keys($this->backup()->list(BackupLayout::RECEIPTS.$prefix)) as $receipt) {
            $copy = BackupLayout::parseReceipt($receipt);
            if ($copy !== null) {
                $copies[$copy['key']][$copy['copy_id']] = $copy['size'];
            }
        }

        return $copies;
    }

    /**
     * Backed-up files that are no longer in the originals bucket.
     *
     * @return array<string, array<string, int>>
     */
    public function missing(): array
    {
        $present = [];
        foreach (['video_prefix', 'photo_prefix', 'derived_prefix'] as $prefix) {
            $present += $this->originals()->list(config("wedding.{$prefix}").'/');
        }

        return array_diff_key($this->copiesUnder(), $present);
    }

    public function exists(string $key): bool
    {
        return $this->originals()->size($key) !== null;
    }

    /**
     * Copy one file back, checked against the checksum taken when it was
     * backed up before the restored object is committed.
     */
    public function restore(string $key, string $copyId, string $to): void
    {
        if ($this->exists($to)) {
            throw new BackupException("{$to} already exists in the originals bucket, so nothing was written.");
        }

        $backup = $this->backup();
        $receipt = json_decode($backup->contents(BackupLayout::receipt($key, $copyId)), true);
        if (! is_array($receipt) || ! isset($receipt['sha256'], $receipt['size'], $receipt['content_type'])) {
            throw new BackupException("The receipt for {$key} cannot be read.");
        }

        $copy = $backup->read(BackupLayout::media($key, $copyId));
        if ($copy['size'] !== $receipt['size']) {
            throw new BackupException("The copy of {$key} in the backup has the wrong size.");
        }

        $this->originals()->write($to, $copy['body'], $receipt['size'], $receipt['content_type'], sha256: $receipt['sha256']);
    }

    /**
     * @return array<string, array{at: CarbonImmutable, rows: int, fingerprint: string}> oldest first
     */
    public function dumps(): array
    {
        return BackupLayout::dumps(array_keys($this->backup()->list(BackupLayout::DUMPS)));
    }

    public function dumpContent(string $dumpKey): string
    {
        return $this->backup()->contents($dumpKey);
    }

    private function originals(): BackupBucket
    {
        return BackupBucket::open((string) config('wedding.disk'));
    }

    private function backup(): BackupBucket
    {
        return BackupBucket::open((string) config('wedding.backup.disk'));
    }
}
