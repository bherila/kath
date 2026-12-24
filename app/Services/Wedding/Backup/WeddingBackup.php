<?php

namespace App\Services\Wedding\Backup;

use App\Models\WeddingUpload;
use Aws\Exception\AwsException;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use GuzzleHttp\Psr7\Utils;
use Throwable;

/**
 * One backup run: dump the table, then copy every original that has no
 * verified copy yet. Nothing in the backup is ever deleted, and a file is
 * only written again when its copy is missing, damaged or was never verified.
 */
class WeddingBackup
{
    /** A dump is written when the rows changed, and at least this often. */
    private const DUMP_EVERY_HOURS = 24;

    /** Give up on this run after so many failures in a row. */
    private const MAX_CONSECUTIVE_FAILURES = 5;

    public function __construct(
        private readonly BackupMonitor $monitor,
        private readonly WeddingUploadsDump $dump,
    ) {}

    /**
     * @return array{copied: int, copied_bytes: int, already_safe: int, remaining: int, unfinished: int, missing_at_source: int, dump_rows: ?int, failures: list<string>}
     */
    public function run(int $maxMinutes): array
    {
        $deadline = now()->addMinutes($maxMinutes);
        $source = BackupBucket::open((string) config('wedding.disk'));
        $backup = BackupBucket::open((string) config('wedding.backup.disk'));
        $result = ['copied' => 0, 'copied_bytes' => 0, 'already_safe' => 0, 'remaining' => 0, 'unfinished' => 0, 'missing_at_source' => 0, 'dump_rows' => null, 'failures' => []];

        // The table first: it is small, and every run should have it even if
        // the files take several runs to catch up.
        try {
            $result['dump_rows'] = $this->backUpTable($backup);
        } catch (Throwable $e) {
            $result['failures'][] = 'Table dump: '.BackupException::describe($e);
        }

        $listedAt = now();
        $originals = [];
        foreach (['video_prefix', 'photo_prefix', 'derived_prefix'] as $prefix) {
            $originals += $source->list(config("wedding.{$prefix}").'/');
        }
        $receipts = $backup->list(BackupLayout::RECEIPTS);
        $media = $backup->list(BackupLayout::MEDIA);

        if ($originals === [] && ($receipts !== [] || ($result['dump_rows'] ?? 0) > 0)) {
            $result['failures'][] = 'The originals bucket lists no files. Check that it is the right bucket and has not been emptied.';
        }

        $result['missing_at_source'] = $this->alertMissingOriginals($originals, $listedAt);
        $unfinished = $this->unfinishedKeys();
        $isSafe = fn (string $key, string $copyId, int $size): bool => isset($receipts[BackupLayout::receipt($key, $copyId)])
            && ($media[BackupLayout::media($key, $copyId)]['size'] ?? null) === $size;

        $queue = [];
        foreach ($originals as $key => $object) {
            if (isset($unfinished[$key])) {
                $result['unfinished']++;
            } elseif ($isSafe($key, BackupLayout::copyId($object['etag'], $object['size']), $object['size'])) {
                $result['already_safe']++;
            } else {
                $queue[$key] = $object;
            }
        }

        // Smallest first, so a huge or failing video cannot hold up the rest.
        uasort($queue, fn (array $a, array $b): int => $a['size'] <=> $b['size']);
        $result['remaining'] = count($queue);
        $consecutiveFailures = 0;

        foreach ($queue as $key => $object) {
            try {
                if ($this->copy($source, $backup, $key, $object)) {
                    $result['copied']++;
                    $result['copied_bytes'] += $object['size'];
                }
                $result['remaining']--;
                $consecutiveFailures = 0;
            } catch (Throwable $e) {
                if ($e instanceof AwsException && $e->getStatusCode() === 412) {
                    // Replaced since it was listed. The next run copies it.
                    continue;
                }
                $result['failures'][] = "{$key}: ".BackupException::describe($e);
                if (++$consecutiveFailures >= self::MAX_CONSECUTIVE_FAILURES) {
                    break;
                }
            }

            if (now()->gte($deadline)) {
                break;
            }
        }

        // A verified copy whose original is gone or has changed cannot be made
        // again, so its loss or damage has to be reported, not skipped.
        foreach (array_keys($receipts) as $receipt) {
            $copy = BackupLayout::parseReceipt($receipt);
            if ($copy === null || $isSafe($copy['key'], $copy['copy_id'], $copy['size'])) {
                continue;
            }
            $current = $originals[$copy['key']] ?? null;
            if ($current === null || BackupLayout::copyId($current['etag'], $current['size']) !== $copy['copy_id']) {
                $result['failures'][] = "{$copy['key']}: its copy in the backup is missing or damaged, and the original is no longer there.";
            }
        }

        if ($result['failures'] === [] && $result['remaining'] === 0) {
            $this->monitor->recordSuccess();
        }

        return $result;
    }

    /**
     * @param  array{size: int, etag: string}  $listed
     * @return bool false when the original has been deleted since it was listed
     */
    private function copy(BackupBucket $source, BackupBucket $backup, string $key, array $listed): bool
    {
        try {
            $original = $source->read($key, $listed['etag']);
        } catch (AwsException $e) {
            if ($e->getStatusCode() === 404) {
                return false;
            }

            throw $e;
        }

        if ($original['size'] !== $listed['size']) {
            throw new BackupException('Its size differs from the listing.');
        }

        $copyId = BackupLayout::copyId($listed['etag'], $listed['size']);
        $sha256 = $backup->write(
            BackupLayout::media($key, $copyId),
            $original['body'],
            $listed['size'],
            $original['content_type'],
            md5: $original['etag_is_md5'] ? $listed['etag'] : null,
        );

        $receipt = json_encode([
            'key' => $key,
            'size' => $listed['size'],
            'sha256' => $sha256,
            'content_type' => $original['content_type'],
            'verified_at' => now()->toIso8601String(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        $backup->write(BackupLayout::receipt($key, $copyId), Utils::streamFor($receipt), strlen($receipt), 'application/json');

        return true;
    }

    private function backUpTable(BackupBucket $backup): int
    {
        $export = $this->dump->export();
        $dumps = BackupLayout::dumps(array_keys($backup->list(BackupLayout::DUMPS)));
        $last = $dumps === [] ? null : end($dumps);
        $now = CarbonImmutable::now();

        $keepDays = (int) config('wedding.backup.dump_retention_days');
        if ($dumps !== [] && reset($dumps)['at']->lt($now->subDays($keepDays + 7))) {
            $this->monitor->alert('dump-retention', "The wedding backup holds table dumps (guest names and emails) older than {$keepDays} days. Check the bucket's lifecycle rule for ".BackupLayout::DUMPS.'.');
        } else {
            $this->monitor->resolve('dump-retention');
        }

        // The site hides saved uploads but never deletes their rows, so fewer
        // rows means some were lost. Earlier dumps still expire on schedule.
        if ($last !== null && $export['rows'] < $last['rows']) {
            $this->monitor->alert('rows-lost', "wedding_uploads has {$export['rows']} saved rows, down from {$last['rows']} at {$last['at']->toDateTimeString()} UTC. If that is not expected, restore the earlier dump before it expires.");
        } else {
            $this->monitor->resolve('rows-lost');
        }

        if ($last === null || $export['fingerprint'] !== $last['fingerprint'] || $last['at']->lt($now->subHours(self::DUMP_EVERY_HOURS))) {
            $backup->write(
                BackupLayout::dump($now, $export['rows'], $export['fingerprint']),
                Utils::streamFor($export['content']),
                strlen($export['content']),
                'application/gzip',
            );
        }

        return $export['rows'];
    }

    /**
     * Files of uploads that never finished or were discarded: the prune
     * command deletes them, so they are not worth keeping forever.
     *
     * @return array<string, int>
     */
    private function unfinishedKeys(): array
    {
        return WeddingUpload::query()
            ->whereIn('status', [WeddingUpload::STATUS_PENDING, WeddingUpload::STATUS_DELETING])
            ->get(['object_key', 'display_key', 'thumbnail_key'])
            ->flatMap(fn (WeddingUpload $upload): array => [$upload->object_key, $upload->display_key, $upload->thumbnail_key])
            ->filter()
            ->flip()
            ->all();
    }

    /**
     * @param  array<string, array{size: int, etag: string}>  $originals
     */
    private function alertMissingOriginals(array $originals, DateTimeInterface $listedAt): int
    {
        $missing = WeddingUpload::query()
            ->whereIn('status', [WeddingUpload::STATUS_READY, WeddingUpload::STATUS_HIDDEN])
            // Uploads that finished after the listing are not in it.
            ->where('updated_at', '<', $listedAt)
            ->pluck('object_key')
            ->reject(fn (string $key): bool => isset($originals[$key]))
            ->count();

        if ($missing > 0) {
            $this->monitor->alert('originals-missing', "{$missing} saved wedding upload(s) have no file in the originals bucket. Restore them from the backup: php artisan wedding:restore missing");
        } else {
            $this->monitor->resolve('originals-missing');
        }

        return $missing;
    }
}
