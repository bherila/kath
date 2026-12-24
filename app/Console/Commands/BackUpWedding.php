<?php

namespace App\Console\Commands;

use App\Services\Wedding\Backup\BackupException;
use App\Services\Wedding\Backup\BackupMonitor;
use App\Services\Wedding\Backup\WeddingBackup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Throwable;

class BackUpWedding extends Command
{
    /** Longer than one large video can take after the run's time is up. */
    private const LOCK_MARGIN_MINUTES = 120;

    protected $signature = 'wedding:backup
        {--minutes= : Start no new file after this long (default WEDDING_BACKUP_MAX_RUN_MINUTES)}';

    protected $description = 'Copy new wedding originals and a dump of wedding_uploads to the backup bucket';

    public function handle(WeddingBackup $backup, BackupMonitor $monitor): int
    {
        $problems = $monitor->configurationProblems();
        if (! $monitor->enabled()) {
            $this->warn('The wedding backup is off, so guest uploads have no second copy. Set WEDDING_BACKUP_ENABLED=true and its bucket settings; see docs/wedding-backup.md.');
            array_map($this->line(...), $problems);

            return self::FAILURE;
        }
        if ($problems !== []) {
            return $this->failRun($monitor, implode(' ', $problems));
        }

        $minutes = max(0, (int) ($this->option('minutes') ?? config('wedding.backup.max_run_minutes')));
        // Expires by itself if the host kills the process.
        $lock = Cache::lock('wedding.backup', ($minutes + self::LOCK_MARGIN_MINUTES) * 60);
        if (! $lock->get()) {
            $this->warn('Another backup run is still going.');

            return self::SUCCESS;
        }

        try {
            $result = $backup->run($minutes);
        } catch (Throwable $e) {
            return $this->failRun($monitor, BackupException::describe($e));
        } finally {
            $lock->release();
        }

        $summary = sprintf(
            'Copied %d file(s) (%s); %d already backed up, %d still to copy, %d unfinished upload(s) left out, %d saved upload(s) missing their original, %s saved row(s) in the table dump.',
            $result['copied'],
            Number::fileSize($result['copied_bytes']),
            $result['already_safe'],
            $result['remaining'],
            $result['unfinished'],
            $result['missing_at_source'],
            $result['dump_rows'] ?? 'no',
        );
        $this->info($summary);
        Log::info("Wedding backup: {$summary}");

        if ($result['failures'] !== []) {
            $count = count($result['failures']);

            return $this->failRun($monitor, "{$count} problem(s). ".implode(' | ', array_slice($result['failures'], 0, 5)));
        }

        if ($result['remaining'] > 0) {
            $this->warn('Not complete yet. The next run carries on from here.');
        }

        return self::SUCCESS;
    }

    private function failRun(BackupMonitor $monitor, string $reason): int
    {
        $message = "Wedding backup failed: {$reason}";
        $this->error($message);
        $monitor->alert('run', $message);

        return self::FAILURE;
    }
}
