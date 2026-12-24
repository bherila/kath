<?php

namespace App\Console\Commands;

use App\Services\Wedding\Backup\BackupException;
use App\Services\Wedding\Backup\BackupMonitor;
use App\Services\Wedding\Backup\WeddingRestore;
use App\Services\Wedding\Backup\WeddingUploadsDump;
use Illuminate\Console\Command;
use Illuminate\Support\Number;
use Throwable;

class RestoreWedding extends Command
{
    protected $signature = 'wedding:restore
        {what : "file" (one file), "missing" (every file the originals bucket lost) or "rows" (the table)}
        {--key= : file: the original object key, e.g. photos/abc.jpg}
        {--copy= : file: which copy, when the backup holds several}
        {--as= : file: restore under this key instead, e.g. restore-test/abc.jpg}
        {--dump= : rows: which dump, instead of the newest}
        {--apply : Do it. Without this the command only says what it would do}';

    protected $description = 'Restore wedding files or rows from the backup, never replacing anything that exists';

    public function handle(BackupMonitor $monitor, WeddingRestore $restore, WeddingUploadsDump $dump): int
    {
        $problems = $monitor->configurationProblems();
        if ($problems !== []) {
            array_map($this->error(...), $problems);

            return self::FAILURE;
        }

        try {
            $done = match ($this->argument('what')) {
                'file' => $this->restoreFile($restore),
                'missing' => $this->restoreMissing($restore),
                'rows' => $this->restoreRows($restore, $dump),
                default => throw new BackupException('Say what to restore: file, missing or rows.'),
            };
        } catch (Throwable $e) {
            $this->error('Restore failed: '.BackupException::describe($e));

            return self::FAILURE;
        }

        if ($done && ! $this->option('apply')) {
            $this->warn('Dry run: nothing was written. Add --apply to do it.');
        }

        return $done ? self::SUCCESS : self::FAILURE;
    }

    private function restoreFile(WeddingRestore $restore): bool
    {
        $key = (string) $this->option('key');
        if ($key === '') {
            $this->error('Give the original object key with --key. For example:');
            foreach (['photo_prefix', 'video_prefix'] as $prefix) {
                $example = array_key_first($restore->copiesUnder(config("wedding.{$prefix}").'/'));
                if ($example !== null) {
                    $this->line("  --key={$example}");
                }
            }

            return false;
        }

        $copies = $restore->copiesUnder($key.'/')[$key] ?? [];
        if ($copies === []) {
            throw new BackupException("The backup has no verified copy of {$key}.");
        }

        $copyId = (string) ($this->option('copy') ?: (count($copies) === 1 ? array_key_first($copies) : ''));
        if (! isset($copies[$copyId])) {
            $this->error("The backup holds these copies of {$key}. Choose one with --copy:");
            foreach ($copies as $id => $size) {
                $this->line("  {$id} (".Number::fileSize($size).')');
            }

            return false;
        }

        $to = (string) ($this->option('as') ?: $key);
        if ($restore->exists($to)) {
            throw new BackupException("{$to} already exists in the originals bucket, so nothing was written. Use --as to restore beside it.");
        }

        if ($this->option('apply')) {
            $restore->restore($key, $copyId, $to);
        }
        $this->info(($this->option('apply') ? 'Restored ' : 'Would restore ')."{$key} to {$to} (".Number::fileSize($copies[$copyId]).').');

        return true;
    }

    private function restoreMissing(WeddingRestore $restore): bool
    {
        $restored = $failed = $bytes = 0;
        foreach ($restore->missing() as $key => $copies) {
            if (count($copies) > 1) {
                $this->warn("{$key} has several copies. Restore it with: wedding:restore file --key={$key}");
                $failed++;

                continue;
            }

            try {
                if ($this->option('apply')) {
                    $restore->restore($key, (string) array_key_first($copies), $key);
                }
                $restored++;
                $bytes += reset($copies);
            } catch (Throwable $e) {
                $this->error("{$key}: ".BackupException::describe($e));
                $failed++;
            }
        }

        $this->info(($this->option('apply') ? 'Restored ' : 'Would restore ')."{$restored} missing file(s) (".Number::fileSize($bytes)."); {$failed} need attention.");

        return $failed === 0;
    }

    private function restoreRows(WeddingRestore $restore, WeddingUploadsDump $dump): bool
    {
        $dumps = $restore->dumps();
        if ($dumps === []) {
            throw new BackupException('The backup has no table dumps.');
        }

        $key = (string) ($this->option('dump') ?: array_key_last($dumps));
        if (! isset($dumps[$key])) {
            throw new BackupException('The backup has no dump with that name.');
        }

        // After a loss, the newest dump is of what was left.
        $fullest = max(array_column($dumps, 'rows'));
        if (! $this->option('dump') && $dumps[$key]['rows'] < $fullest) {
            $this->error("The newest dump has {$dumps[$key]['rows']} rows, but an earlier one has {$fullest}. Choose one with --dump:");
            foreach (array_slice($dumps, -30, null, true) as $name => $info) {
                $this->line("  {$name} ({$info['rows']} rows)");
            }

            return false;
        }

        $result = $dump->import($restore->dumpContent($key), (bool) $this->option('apply'));
        $this->line("Using {$key}.");
        $this->info(($this->option('apply') ? 'Added ' : 'Would add ')."{$result['missing']} of its {$result['rows']} row(s); the others are already in the table and were left alone.");

        return true;
    }
}
