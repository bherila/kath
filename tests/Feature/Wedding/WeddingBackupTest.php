<?php

namespace Tests\Feature\Wedding;

use App\Models\WeddingUpload;
use App\Services\Wedding\Backup\BackupBucket;
use App\Services\Wedding\Backup\BackupException;
use App\Services\Wedding\Backup\BackupLayout;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;

class WeddingBackupTest extends WeddingTestCase
{
    private InMemoryS3 $originals;

    private InMemoryS3 $backup;

    /** @var list<string> */
    private array $alerts = [];

    /** @var list<string> */
    private array $logged = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->originals = new InMemoryS3;
        $this->backup = new InMemoryS3;
        $access = ['key' => 'test', 'secret' => 'test', 'region' => 'auto'];
        config([
            'filesystems.disks.r2' => [...config('filesystems.disks.r2'), ...$access, 'bucket' => 'originals', 'endpoint' => 'https://source.example.test', 'handler' => $this->originals],
            'filesystems.disks.r2_hls.bucket' => 'streams',
            'filesystems.disks.wedding_backup' => [...config('filesystems.disks.wedding_backup'), ...$access, 'bucket' => 'second-copy', 'endpoint' => 'https://backup.example.test', 'handler' => $this->backup],
            'wedding.backup.enabled' => true,
            'logging.default' => 'null',
        ]);
        Event::listen(function (MessageLogged $log): void {
            $this->logged[] = $log->message.json_encode($log->context);
            if ($log->level === 'critical') {
                $this->alerts[] = $log->message;
            }
        });
    }

    protected function tearDown(): void
    {
        // Checked for every scenario: the originals are only written to by a
        // restore, and nothing here ever deletes. (InMemoryS3 has no deletes.)
        foreach ([$this->originals, $this->backup] as $bucket) {
            foreach ($bucket->calls as [$operation]) {
                $this->assertStringNotContainsString('Delete', $operation);
            }
        }

        parent::tearDown();
    }

    private function mediaKey(string $key): string
    {
        $object = $this->originals->objects[$key];

        return BackupLayout::media($key, BackupLayout::copyId($object['etag'], strlen($object['body'])));
    }

    /** @param array<string, mixed> $attributes */
    private function photo(string $content = 'photo', array $attributes = []): WeddingUpload
    {
        $upload = $this->makeUpload($attributes);
        $this->originals->put($upload->object_key, $content, 'image/jpeg');

        return $upload;
    }

    /** A video the browser uploaded in two parts, and that is copied in two. */
    private function video(): WeddingUpload
    {
        $upload = $this->makeUpload(['kind' => WeddingUpload::KIND_VIDEO, 'object_key' => 'videos/clip.mp4', 'mime_type' => 'video/mp4']);
        $parts = [random_bytes(BackupBucket::PART_BYTES), random_bytes(1000)];
        $this->originals->put('videos/clip.mp4', implode('', $parts), 'video/mp4', InMemoryS3::multipartEtag($parts));

        return $upload;
    }

    public function test_a_run_copies_every_original_and_dumps_the_table(): void
    {
        $photo = $this->photo('photo', ['display_key' => 'derived/a/display.jpg']);
        $this->originals->put('derived/a/display.jpg', 'display');
        $this->originals->put('videos/ceremony.mp4', 'ceremony');
        $this->originals->put('elsewhere/file.txt', 'not ours');
        $this->video();

        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 4 file(s)')->assertSuccessful();

        foreach ([$photo->object_key, 'derived/a/display.jpg', 'videos/ceremony.mp4', 'videos/clip.mp4'] as $key) {
            $copy = $this->backup->objects[$this->mediaKey($key)];
            $this->assertSame($this->originals->objects[$key]['body'], $copy['body']);
            $this->assertSame($this->originals->objects[$key]['type'], $copy['type']);
        }
        $this->assertCount(4, $this->backup->keys('media/'));
        $this->assertCount(4, $this->backup->keys('receipts/'));
        $this->assertCount(1, $this->backup->keys('db/'));
        $this->assertSame([], $this->backup->uploads);
        $this->assertSame([], $this->originals->written());
        $this->assertSame([], $this->alerts);
        $this->artisan('wedding:backup-check')->expectsOutputToContain('The last complete backup was at')->assertSuccessful();
    }

    public function test_the_backup_needs_only_list_read_and_write_permissions(): void
    {
        $this->photo();
        $this->video();
        $this->artisan('wedding:backup')->assertSuccessful();

        $operations = array_values(array_unique(array_column($this->backup->calls, 0)));
        sort($operations);
        $this->assertSame(['CompleteMultipartUpload', 'CreateMultipartUpload', 'HeadObject', 'ListObjectsV2', 'PutObject', 'UploadPart'], $operations);
    }

    public function test_a_second_run_copies_nothing_again(): void
    {
        $this->photo();
        $this->video();
        $this->artisan('wedding:backup')->assertSuccessful();
        $written = $this->backup->written();
        $this->originals->calls = [];

        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 0 file(s) (0 B); 2 already backed up')->assertSuccessful();

        $this->assertSame($written, $this->backup->written());
        $this->assertSame(['ListObjectsV2'], array_values(array_unique(array_column($this->originals->calls, 0))));
    }

    public function test_deleting_or_replacing_an_original_leaves_the_earlier_copy(): void
    {
        $deleted = $this->photo('deleted later');
        $replaced = $this->photo('first');
        $this->artisan('wedding:backup')->assertSuccessful();
        $before = $this->backup->objects;

        unset($this->originals->objects[$deleted->object_key]);
        $deleted->delete();
        $this->originals->put($replaced->object_key, 'other');
        $this->artisan('wedding:backup')->assertSuccessful();

        foreach ($before as $key => $object) {
            $this->assertSame($object, $this->backup->objects[$key], $key);
        }
        $bodies = array_map(fn (string $key): string => $this->backup->objects[$key]['body'], $this->backup->keys("media/{$replaced->object_key}/"));
        $this->assertEqualsCanonicalizing(['first', 'other'], $bodies);
    }

    public function test_unfinished_uploads_are_left_out_until_they_complete(): void
    {
        $pending = $this->photo('half done', ['status' => WeddingUpload::STATUS_PENDING, 'thumbnail_key' => 'derived/p/thumb.jpg']);
        $this->originals->put('derived/p/thumb.jpg', 'thumb');
        $this->artisan('wedding:backup')->expectsOutputToContain('2 unfinished upload(s) left out')->assertSuccessful();
        $this->assertSame([], $this->backup->keys('media/'));

        $pending->forceFill(['status' => WeddingUpload::STATUS_READY])->save();
        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 2 file(s)')->assertSuccessful();
    }

    public function test_a_run_stops_at_its_time_limit_and_the_next_one_continues(): void
    {
        $this->photo('smallest');
        $this->photo('the second smallest');
        $this->photo('and this is the largest of the three');

        $this->artisan('wedding:backup', ['--minutes' => 0])->expectsOutputToContain('2 still to copy')->assertSuccessful();
        $this->assertCount(1, $this->backup->keys('media/'));
        $this->assertSame('smallest', $this->backup->objects[$this->backup->keys('media/')[0]]['body']);
        // Unfinished is not a success: the overdue check keeps counting.
        $this->artisan('wedding:backup-check')->expectsOutputToContain('No backup has completed yet.')->assertSuccessful();

        $this->artisan('wedding:backup', ['--minutes' => 0])->assertSuccessful();
        $this->artisan('wedding:backup', ['--minutes' => 0])->assertSuccessful();
        $this->assertCount(3, $this->backup->keys('media/'));
        $this->artisan('wedding:backup-check')->expectsOutputToContain('The last complete backup was at')->assertSuccessful();
    }

    public function test_content_that_does_not_match_its_checksum_is_never_stored(): void
    {
        $bad = $this->photo('damaged in transit');
        $this->originals->objects[$bad->object_key]['etag'] = md5('what the guest uploaded');
        $good = $this->photo('a good photo, larger than the bad one');

        $this->artisan('wedding:backup')->expectsOutputToContain('does not match its checksum')->assertFailed();

        // The rest of the run still happens, and the failure is alerted.
        $this->assertSame([$this->mediaKey($good->object_key)], $this->backup->keys('media/'));
        $this->assertCount(1, $this->alerts);
        $this->assertStringContainsString($bad->object_key, $this->alerts[0]);
    }

    public function test_a_copy_that_was_never_verified_is_made_again(): void
    {
        $photo = $this->photo();
        // The run dies between storing the file and its receipt.
        $this->backup->intercept = fn (string $operation, string $key): ?string => $operation === 'PutObject' && str_starts_with($key, 'receipts/') ? 'AccessDenied' : null;
        $this->artisan('wedding:backup')->assertFailed();
        $this->assertSame([$this->mediaKey($photo->object_key)], $this->backup->keys('media/'));

        $this->backup->intercept = null;
        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 1 file(s)')->assertSuccessful();
        $this->assertCount(1, $this->backup->keys('receipts/'));
    }

    public function test_a_failed_part_leaves_no_object_and_no_open_upload(): void
    {
        $this->video();
        $parts = 0;
        $this->backup->intercept = function (string $operation) use (&$parts): ?string {
            return $operation === 'UploadPart' && ++$parts === 2 ? 'AccessDenied' : null;
        };

        $this->artisan('wedding:backup')->expectsOutputToContain('UploadPart failed: AccessDenied (HTTP 403)')->assertFailed();

        $this->assertSame([], $this->backup->keys('media/'));
        $this->assertSame([], $this->backup->uploads);
    }

    public function test_a_download_that_ends_early_never_becomes_a_copy(): void
    {
        foreach ([100, BackupBucket::PART_BYTES + 100] as $size) {
            try {
                BackupBucket::open('wedding_backup')->write('media/cut-off', Utils::streamFor(str_repeat('x', $size - 1)), $size, 'video/mp4');
                $this->fail('A short read was accepted.');
            } catch (BackupException $e) {
                $this->assertStringContainsString('before the end of the file', $e->getMessage());
            }
        }

        $this->assertSame([], $this->backup->objects);
        $this->assertSame([], $this->backup->uploads);
    }

    public function test_an_original_replaced_during_the_run_waits_for_the_next_one(): void
    {
        $photo = $this->photo('listed');
        $this->originals->intercept = function (string $operation, string $key, InMemoryS3 $bucket) use ($photo): null {
            if ($operation === 'GetObject') {
                $bucket->put($photo->object_key, 'changed');
            }

            return null;
        };
        $this->artisan('wedding:backup')->expectsOutputToContain('1 still to copy')->assertSuccessful();
        $this->assertSame([], $this->backup->keys('media/'));

        $this->originals->intercept = null;
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->assertSame('changed', $this->backup->objects[$this->mediaKey($photo->object_key)]['body']);
    }

    public function test_an_original_deleted_during_the_run_is_not_a_failure(): void
    {
        $photo = $this->photo();
        $this->originals->intercept = function (string $operation, string $key, InMemoryS3 $bucket) use ($photo): null {
            if ($operation === 'GetObject') {
                unset($bucket->objects[$photo->object_key]);
            }

            return null;
        };

        $this->artisan('wedding:backup')->assertSuccessful();
        $this->assertSame([], $this->backup->keys('media/'));
    }

    public function test_a_lost_copy_is_replaced_from_the_original_or_reported(): void
    {
        $photo = $this->photo();
        $this->artisan('wedding:backup')->assertSuccessful();
        $copy = $this->mediaKey($photo->object_key);

        unset($this->backup->objects[$copy]);
        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 1 file(s)')->assertSuccessful();
        $this->assertArrayHasKey($copy, $this->backup->objects);

        unset($this->backup->objects[$copy]);
        $this->originals->put($photo->object_key, 'replaced');
        $this->artisan('wedding:backup')->expectsOutputToContain('the original is no longer there')->assertFailed();
    }

    public function test_an_unexpectedly_empty_originals_bucket_fails_the_run(): void
    {
        $this->photo();
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->originals->objects = [];

        $this->artisan('wedding:backup')->expectsOutputToContain('lists no files')->assertFailed();
        $this->assertCount(1, $this->backup->keys('media/'));
    }

    public function test_a_saved_upload_without_its_original_is_alerted_once(): void
    {
        $lost = $this->photo('lost');
        $this->photo('kept');
        $this->artisan('wedding:backup')->assertSuccessful();
        unset($this->originals->objects[$lost->object_key]);

        $this->travel(1)->hours();
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('wedding:backup')->assertSuccessful();

        $this->assertCount(1, $this->alerts);
        $this->assertStringContainsString('1 saved wedding upload(s) have no file', $this->alerts[0]);
    }

    public function test_the_dump_is_written_when_rows_change_and_at_least_daily(): void
    {
        $this->photo();
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->travel(1)->hours();
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->assertCount(1, $this->backup->keys('db/'));

        $this->photo('another');
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->assertCount(2, $this->backup->keys('db/'));

        $this->travel(25)->hours();
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->assertCount(3, $this->backup->keys('db/'));
    }

    public function test_lost_rows_and_dumps_past_their_retention_are_alerted(): void
    {
        $photo = $this->photo();
        $this->photo('second');
        $this->artisan('wedding:backup')->assertSuccessful();

        $photo->delete();
        $this->travel(98)->days();
        $this->artisan('wedding:backup')->assertSuccessful();

        $this->assertCount(2, $this->alerts);
        $this->assertStringContainsString('older than 90 days', $this->alerts[0]);
        $this->assertStringContainsString('has 1 saved rows, down from 2', $this->alerts[1]);
    }

    public function test_guest_details_reach_only_the_dump_and_never_a_log_or_the_output(): void
    {
        $this->photo('photo', ['guest_email' => 'private@example.test', 'guest_name' => 'Private Person', 'uploader_ip' => '192.0.2.44', 'original_filename' => 'private-file.jpg']);
        $this->assertSame(0, Artisan::call('wedding:backup'));
        $seen = Artisan::output();

        $dump = (string) gzdecode($this->backup->objects[$this->backup->keys('db/')[0]]['body']);
        $this->assertStringContainsString('private@example.test', $dump);
        $this->assertStringNotContainsString('192.0.2.44', $dump);

        // A database error quotes the row it failed on.
        DB::listen(function (QueryExecuted $query): void {
            if (str_contains($query->sql, 'order by "id" asc')) {
                throw new QueryException('sqlite', 'select', ['private@example.test'], new \RuntimeException('private@example.test'));
            }
        });
        $this->assertSame(1, Artisan::call('wedding:backup'));
        $seen .= Artisan::output().implode("\n", $this->logged).implode("\n", array_merge($this->backup->keys('media/'), $this->backup->keys('receipts/')));
        foreach ($this->backup->keys('receipts/') as $receipt) {
            $seen .= $this->backup->objects[$receipt]['body'];
        }

        $this->assertStringContainsString('Table dump: QueryException', $seen);
        foreach (['private@example.test', 'Private Person', 'private-file', '192.0.2.44'] as $detail) {
            $this->assertStringNotContainsString($detail, $seen);
        }
    }

    public function test_a_failing_backup_alerts_once_until_it_recovers(): void
    {
        $this->photo();
        $broken = fn (): string => 'AccessDenied';

        $this->backup->intercept = $broken;
        $this->artisan('wedding:backup')->assertFailed();
        $this->artisan('wedding:backup')->assertFailed();
        $this->assertSame(['Wedding backup failed: ListObjectsV2 failed: AccessDenied (HTTP 403)'], $this->alerts);

        $this->travel(25)->hours();
        $this->artisan('wedding:backup')->assertFailed();
        $this->assertCount(2, $this->alerts);

        $this->backup->intercept = null;
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->backup->intercept = $broken;
        $this->artisan('wedding:backup')->assertFailed();
        $this->assertCount(3, $this->alerts);
    }

    public function test_an_overdue_backup_is_alerted_and_turns_the_health_check_red(): void
    {
        $this->get('/up')->assertOk();
        $this->artisan('wedding:backup-check')->assertSuccessful();

        // Never completed since it was turned on.
        $this->travel(27)->hours();
        $this->artisan('wedding:backup-check')->expectsOutputToContain('since it was turned on')->assertFailed();
        $this->get('/up')->assertServerError();
        $this->assertCount(1, $this->alerts);

        $this->artisan('wedding:backup')->assertSuccessful();
        $this->artisan('wedding:backup-check')->assertSuccessful();
        $this->get('/up')->assertOk();

        // Completed, then stopped.
        $this->travel(27)->hours();
        $this->artisan('wedding:backup-check')->expectsOutputToContain('No wedding backup has completed for 26 hours')->assertFailed();
        $this->get('/up')->assertServerError();
        $this->assertCount(2, $this->alerts);

        config(['wedding.backup.enabled' => false]);
        $this->get('/up')->assertOk();
    }

    public function test_the_alert_also_goes_to_the_configured_channel(): void
    {
        config(['logging.channels.pager' => ['driver' => 'single', 'path' => Storage::disk('local')->path('pager.log')], 'wedding.backup.alert_channel' => 'pager']);

        $this->artisan('wedding:backup-check', ['--test-alert' => true])
            ->expectsOutputToContain('Alerts go to log channel(s): null, pager.')
            ->assertSuccessful();

        $this->assertStringContainsString('CRITICAL: Test alert', (string) Storage::disk('local')->get('pager.log'));
    }

    public function test_it_is_off_by_default_and_says_so(): void
    {
        $this->assertFalse((require config_path('wedding.php'))['backup']['enabled']);
        config(['wedding.backup.enabled' => false, 'filesystems.disks.wedding_backup.bucket' => null]);

        $this->artisan('wedding:backup')
            ->expectsOutputToContain('The wedding backup is off')
            ->expectsOutputToContain('WEDDING_BACKUP_BUCKET is not set.')
            ->assertFailed();

        $this->assertSame([], $this->backup->calls);
        $this->assertSame([], $this->alerts);
        $this->assertFalse($this->scheduled('wedding:backup')->filtersPass($this->app));
    }

    public function test_an_unusable_configuration_is_refused_and_alerted(): void
    {
        foreach ([
            [['filesystems.disks.wedding_backup.bucket' => 'Originals'], 'same name as a bucket being backed up'],
            [['filesystems.disks.wedding_backup.bucket' => 'streams'], 'same name as a bucket being backed up'],
            [['filesystems.disks.wedding_backup.secret' => ''], 'WEDDING_BACKUP_SECRET_ACCESS_KEY is not set.'],
            [['wedding.backup.alert_channel' => 'nowhere'], 'WEDDING_BACKUP_ALERT_CHANNEL is not a channel'],
        ] as [$change, $message]) {
            $original = config()->get(array_keys($change));
            config($change);
            $this->artisan('wedding:backup')->expectsOutputToContain($message)->assertFailed();
            $this->artisan('wedding:restore', ['what' => 'missing', '--apply' => true])->expectsOutputToContain($message)->assertFailed();
            config($original);
        }

        $this->assertSame([], $this->backup->calls);
        $this->assertSame([], $this->originals->calls);
        $this->assertCount(1, $this->alerts);
    }

    public function test_only_one_run_goes_at_a_time(): void
    {
        $this->photo();
        $lock = Cache::lock('wedding.backup', 60);
        $lock->get();
        $this->artisan('wedding:backup')->expectsOutputToContain('still going')->assertSuccessful();
        $this->assertSame([], $this->backup->calls);

        $lock->release();
        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 1 file(s)')->assertSuccessful();
    }

    public function test_it_is_scheduled_hourly_and_carries_on_after_the_hub_is_frozen(): void
    {
        config(['wedding.migration_frozen' => true, 'wedding.external_url' => 'https://events.example.test']);

        $this->assertSame('17 * * * *', $this->scheduled('wedding:backup')->expression);
        $this->assertTrue($this->scheduled('wedding:backup')->filtersPass($this->app));
        $this->assertTrue($this->scheduled('wedding:backup-check')->filtersPass($this->app));

        $this->photo();
        $this->artisan('wedding:backup')->expectsOutputToContain('Copied 1 file(s)')->assertSuccessful();
    }

    private function scheduled(string $command): \Illuminate\Console\Scheduling\Event
    {
        return collect(app(Schedule::class)->events())
            ->sole(fn ($event): bool => str_ends_with((string) $event->command, $command));
    }

    public function test_one_photo_can_be_restored_after_it_is_lost(): void
    {
        $photo = $this->photo('the only copy');
        $this->artisan('wedding:backup')->assertSuccessful();
        $lost = $this->originals->objects[$photo->object_key];
        unset($this->originals->objects[$photo->object_key]);

        $this->artisan('wedding:restore', ['what' => 'file'])->expectsOutputToContain("--key={$photo->object_key}")->assertFailed();
        $this->artisan('wedding:restore', ['what' => 'file', '--key' => $photo->object_key])
            ->expectsOutputToContain('Dry run: nothing was written.')->assertSuccessful();
        $this->assertSame([], $this->originals->objects);

        $this->artisan('wedding:restore', ['what' => 'file', '--key' => $photo->object_key, '--apply' => true])->assertSuccessful();
        $this->assertSame($lost, $this->originals->objects[$photo->object_key]);
    }

    public function test_one_large_video_can_be_restored_beside_the_original(): void
    {
        $this->video();
        $this->artisan('wedding:backup')->assertSuccessful();

        $this->artisan('wedding:restore', ['what' => 'file', '--key' => 'videos/clip.mp4', '--as' => 'restore-test/clip.mp4', '--apply' => true])->assertSuccessful();

        $restored = $this->originals->objects['restore-test/clip.mp4'];
        $this->assertSame(hash('sha256', $this->originals->objects['videos/clip.mp4']['body']), hash('sha256', $restored['body']));
        $this->assertSame('video/mp4', $restored['type']);
        $this->assertSame(['restore-test/clip.mp4'], $this->originals->written());
    }

    public function test_a_restore_never_replaces_an_existing_file(): void
    {
        $photo = $this->photo('current');
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->originals->put($photo->object_key, 'changed since');

        $this->artisan('wedding:restore', ['what' => 'file', '--key' => $photo->object_key, '--apply' => true])
            ->expectsOutputToContain('already exists')->assertFailed();
        $this->artisan('wedding:restore', ['what' => 'missing', '--apply' => true])
            ->expectsOutputToContain('Restored 0 missing file(s)')->assertSuccessful();

        $this->assertSame([], $this->originals->written());
    }

    public function test_a_damaged_copy_is_not_restored(): void
    {
        $photo = $this->photo('photo');
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->backup->objects[$this->mediaKey($photo->object_key)]['body'] = 'phoTo';
        unset($this->originals->objects[$photo->object_key]);

        $this->artisan('wedding:restore', ['what' => 'missing', '--apply' => true])
            ->expectsOutputToContain('does not match its checksum')->assertFailed();
        $this->assertSame([], $this->originals->objects);
    }

    public function test_every_missing_file_can_be_restored_and_several_copies_need_a_choice(): void
    {
        $photo = $this->photo('one');
        $changed = $this->photo('first');
        $this->video();
        $this->artisan('wedding:backup')->assertSuccessful();
        $first = BackupLayout::copyId(md5('first'), 5);
        $this->originals->put($changed->object_key, 'later');
        $this->artisan('wedding:backup')->assertSuccessful();
        $this->originals->objects = [];

        $this->artisan('wedding:restore', ['what' => 'missing', '--apply' => true])
            ->expectsOutputToContain("{$changed->object_key} has several copies")
            ->expectsOutputToContain('Restored 2 missing file(s)')
            ->assertFailed();
        $this->assertSame([$photo->object_key, 'videos/clip.mp4'], $this->originals->keys());

        $this->artisan('wedding:restore', ['what' => 'file', '--key' => $changed->object_key, '--apply' => true])
            ->expectsOutputToContain('Choose one with --copy')->assertFailed();
        $this->artisan('wedding:restore', ['what' => 'file', '--key' => $changed->object_key, '--copy' => $first, '--apply' => true])->assertSuccessful();
        $this->assertSame('first', $this->originals->objects[$changed->object_key]['body']);
    }

    public function test_the_table_rows_can_be_restored(): void
    {
        $best = $this->photo('best', ['guest_email' => 'one@example.test', 'perceptual_hashes' => ['abc'], 'captured_at' => '2026-10-10 20:30:00']);
        // Points at a later row, so links cannot be restored in one pass.
        $copy = $this->photo('copy');
        $later = $this->photo('later', ['status' => WeddingUpload::STATUS_HIDDEN]);
        $copy->forceFill(['duplicate_of_id' => $later->id])->save();
        $this->photo('unfinished', ['status' => WeddingUpload::STATUS_PENDING]);
        $rows = DB::table('wedding_uploads')->where('status', '!=', 'pending')->orderBy('id')->get()->all();
        $this->artisan('wedding:backup')->assertSuccessful();
        DB::table('wedding_uploads')->delete();

        $this->artisan('wedding:restore', ['what' => 'rows'])->expectsOutputToContain('Would add 3 of its 3 row(s)')->assertSuccessful();
        $this->assertDatabaseCount('wedding_uploads', 0);

        $this->artisan('wedding:restore', ['what' => 'rows', '--apply' => true])->expectsOutputToContain('Added 3 of its 3 row(s)')->assertSuccessful();
        $this->assertEquals($rows, DB::table('wedding_uploads')->orderBy('id')->get()->all());
        $this->assertSame(['abc'], $best->fresh()->perceptual_hashes);
    }

    public function test_restoring_rows_keeps_existing_ones_and_works_around_reused_ids(): void
    {
        $kept = $this->photo('kept', ['guest_name' => 'Before']);
        $lost = $this->photo('lost');
        $link = $this->photo('link', ['duplicate_of_id' => $lost->id]);
        $this->artisan('wedding:backup')->assertSuccessful();

        $kept->forceFill(['guest_name' => 'After'])->save();
        DB::table('wedding_uploads')->whereIn('id', [$link->id, $lost->id])->delete();
        $new = $this->photo('new');
        $new->forceFill(['id' => $lost->id])->save();

        $this->artisan('wedding:restore', ['what' => 'rows', '--apply' => true])->expectsOutputToContain('Added 2 of its 3 row(s)')->assertSuccessful();

        $this->assertSame('After', $kept->fresh()->guest_name);
        $this->assertSame($new->ulid, WeddingUpload::query()->findOrFail($lost->id)->ulid);
        $restored = WeddingUpload::query()->where('ulid', $link->ulid)->sole();
        $this->assertSame($lost->ulid, $restored->duplicateOf->ulid);
    }

    public function test_the_newest_dump_is_not_used_blindly_after_rows_were_lost(): void
    {
        $this->photo();
        $this->artisan('wedding:backup')->assertSuccessful();
        $full = $this->backup->keys('db/')[0];
        DB::table('wedding_uploads')->delete();
        $this->travel(1)->hours();
        $this->artisan('wedding:backup')->assertSuccessful();

        $this->artisan('wedding:restore', ['what' => 'rows', '--apply' => true])
            ->expectsOutputToContain('The newest dump has 0 rows, but an earlier one has 1.')->assertFailed();
        $this->artisan('wedding:restore', ['what' => 'rows', '--dump' => $full, '--apply' => true])->assertSuccessful();
        $this->assertDatabaseCount('wedding_uploads', 1);
    }

    public function test_a_failed_row_restore_changes_nothing_and_quotes_no_guest_details(): void
    {
        $this->photo('photo', ['guest_email' => 'private@example.test']);
        $this->artisan('wedding:backup')->assertSuccessful();
        DB::table('wedding_uploads')->delete();
        $dump = $this->backup->keys('db/')[0];
        [$header, $row] = explode("\n", (string) gzdecode($this->backup->objects[$dump]['body']));
        $bad = [...json_decode($row, true), 'id' => 99, 'ulid' => 'another', 'object_key' => null];
        $this->backup->put($dump, (string) gzencode(str_replace('"rows":1', '"rows":2', $header)."\n{$row}\n".json_encode($bad)));

        $this->assertSame(1, Artisan::call('wedding:restore', ['what' => 'rows', '--apply' => true]));

        $output = Artisan::output();
        $this->assertStringContainsString('The database refused a row (SQLSTATE 23000). Nothing was restored.', $output);
        $this->assertStringNotContainsString('private@example.test', $output);
        $this->assertDatabaseCount('wedding_uploads', 0);
    }
}
