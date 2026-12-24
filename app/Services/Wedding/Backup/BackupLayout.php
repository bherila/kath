<?php

namespace App\Services\Wedding\Backup;

use Carbon\CarbonImmutable;

/**
 * Names in the backup bucket.
 *
 *   media/<original key>/<copy id>.<ext>   the file
 *   receipts/<original key>/<copy id>.json written once the file is verified
 *   db/wedding_uploads-<time>-<rows>-<fingerprint>.ndjson.gz
 *
 * A copy id is the original's ETag and size, so changed content under the
 * same original key gets a name of its own and both copies stay.
 */
final class BackupLayout
{
    public const MEDIA = 'media/';

    public const RECEIPTS = 'receipts/';

    public const DUMPS = 'db/';

    public static function copyId(string $etag, int $size): string
    {
        return (preg_match('/^[A-Za-z0-9-]{1,80}$/', $etag) === 1 ? $etag : hash('sha256', $etag)).'-'.$size;
    }

    public static function media(string $key, string $copyId): string
    {
        $extension = pathinfo($key, PATHINFO_EXTENSION);

        return self::MEDIA.$key.'/'.$copyId.($extension === '' ? '' : '.'.$extension);
    }

    public static function receipt(string $key, string $copyId): string
    {
        return self::RECEIPTS.$key.'/'.$copyId.'.json';
    }

    /**
     * @return array{key: string, copy_id: string, size: int}|null
     */
    public static function parseReceipt(string $receiptKey): ?array
    {
        if (preg_match('#^'.self::RECEIPTS.'(.+)/([^/]+-(\d+))\.json$#', $receiptKey, $match) !== 1) {
            return null;
        }

        return ['key' => $match[1], 'copy_id' => $match[2], 'size' => (int) $match[3]];
    }

    public static function dump(CarbonImmutable $at, int $rows, string $fingerprint): string
    {
        return self::DUMPS.'wedding_uploads-'.$at->utc()->format('Ymd\THis\Z')."-{$rows}-{$fingerprint}.ndjson.gz";
    }

    /**
     * @return array{at: CarbonImmutable, rows: int, fingerprint: string}|null
     */
    public static function parseDump(string $dumpKey): ?array
    {
        if (preg_match('#^'.self::DUMPS.'wedding_uploads-(\d{8}T\d{6})Z-(\d+)-([0-9a-f]+)\.ndjson\.gz$#', $dumpKey, $match) !== 1) {
            return null;
        }

        return [
            'at' => CarbonImmutable::createFromFormat('!Ymd\THis', $match[1], 'UTC'),
            'rows' => (int) $match[2],
            'fingerprint' => $match[3],
        ];
    }

    /**
     * Dumps among the listed keys, oldest first.
     *
     * @param  iterable<string>  $keys
     * @return array<string, array{at: CarbonImmutable, rows: int, fingerprint: string}>
     */
    public static function dumps(iterable $keys): array
    {
        $dumps = [];
        foreach ($keys as $key) {
            if (($dump = self::parseDump($key)) !== null) {
                $dumps[$key] = $dump;
            }
        }
        ksort($dumps);

        return $dumps;
    }
}
