# Wedding upload backup

Guest photos and videos cannot be recreated. `php artisan wedding:backup` copies them,
and the `wedding_uploads` table, to a second bucket. It uses the app's own scheduler, so
the host needs no extra tool. Nothing is backed up until you configure it.

Keep real bucket names, hosts and keys in the private infrastructure notes, not here.

## What it does

| In the backup bucket | Content |
| --- | --- |
| `media/<original key>/<copy id>.<ext>` | Each file under `videos/`, `photos/` and `derived/` |
| `receipts/<original key>/<copy id>.json` | Written after the file is verified: size, SHA-256, content type |
| `db/wedding_uploads-<time>-<rows>-<fingerprint>.ndjson.gz` | The table's saved rows |

- It only adds. Deleting an original leaves its copy. An original replaced under the same
  key gets a second copy, because the copy id comes from the content (ETag and size).
- Every request to the backup carries an MD5 that the bucket checks, and the stored size
  is checked afterwards. When the original's ETag is an MD5 (single uploads, not multipart
  ones), the download is checked against it too.
- Files are streamed in 8 MB parts. A run needs about 25 MB of extra memory, whatever the
  size of the video.
- It runs hourly, smallest files first, and starts no new file after 20 minutes. The next
  run skips verified copies and carries on.
- Unfinished uploads are left out. So are HLS streams, which can be made again.
- The dump is written when the rows change, and at least daily.
- It keeps running after `WEDDING_MIGRATION_FROZEN` or `WEDDING_EXTERNAL_URL` is set. It
  covers only this app's table and those three folders, not what another app adds.

## Personal data

- The dump holds guests' names, email addresses, file names, capture times and hashed
  session tokens. It leaves out IP addresses. The photos and videos show people, and the
  originals can contain the place they were taken.
- The bucket must be private and encrypted at rest. Few people should have access.
- Dumps are kept for 90 days by a rule on the bucket, because the app cannot delete there.
  The app alerts if it finds one that is a week past that. Files are kept until you
  delete them.
- If a guest asks for something to be deleted, delete the original first, or the next run
  copies it again. Then, by hand and with an admin login, delete everything under
  `media/<original key>/` and `receipts/<original key>/` in the backup. Their row leaves the dumps within 90 days once it is gone
  from the table. Delete the receipt with the file, or the next run reports a damaged copy.

## Set up

1. Create a private bucket with a different provider from the originals. Its name must
   differ from the originals and HLS buckets; the app refuses the same name.
2. Add bucket rules:
   - expire `db/` after 90 days (old versions too, if versioning is on);
   - abort incomplete multipart uploads after 7 days;
   - no expiry on `media/` or `receipts/`.
3. Turn on versioning or object lock for `media/` and `receipts/` if the provider has it.
   A key that can write can also overwrite, so this protects against a stolen key.
4. Create an access key for this bucket only, without delete. In S3 terms:
   - `s3:ListBucket` on the bucket;
   - `s3:GetObject`, `s3:PutObject` and `s3:AbortMultipartUpload` on its objects.

   If the provider only offers read-and-write keys that can also delete, step 3 is
   needed rather than optional.
5. Set these in the server's `.env`:

   ```dotenv
   WEDDING_BACKUP_ENABLED=true
   WEDDING_BACKUP_BUCKET=example-second-copy
   WEDDING_BACKUP_REGION=example-region
   WEDDING_BACKUP_ENDPOINT=https://s3.example-region.example.com
   WEDDING_BACKUP_ACCESS_KEY_ID=
   WEDDING_BACKUP_SECRET_ACCESS_KEY=
   WEDDING_BACKUP_ALERT_CHANNEL=slack
   LOG_SLACK_WEBHOOK_URL=
   ```

   Leave the endpoint blank for Amazon S3. If you change the retention rule, set
   `WEDDING_BACKUP_DUMP_RETENTION_DAYS` to match. Then run `php artisan config:cache`.

## Alerts

Alerts are critical log messages. They go to the default log, which nobody is told about,
and to `WEDDING_BACKUP_ALERT_CHANNEL`. The app already has a `slack` channel; any other
channel in `config/logging.php` works too. The same unresolved problem is repeated daily.

| Alert | Meaning |
| --- | --- |
| Backup failed | A run hit an error. It names the step and the first five files. |
| No backup has completed for 26 hours | Runs are failing, being killed, or never catching up. |
| Saved uploads have no file | Originals are gone. Restore them. |
| Fewer saved rows | Rows were lost. Restore the earlier dump before it expires. |
| Dumps older than 90 days | The bucket's expiry rule is missing or not working. |

If the scheduler itself stops, the app cannot send anything. For that, `/up` returns HTTP
500 while the backup is overdue. **Point an uptime monitor at `/up`.** The site itself
keeps working.

## First run

On the server, in the app's folder, with its PHP 8.5:

1. `php artisan wedding:backup-check --test-alert`, and confirm that the alert arrives.
2. `php artisan wedding:backup --minutes=600`, in a session that survives a disconnect.
   Repeat until it reports `0 still to copy`.
3. `php artisan wedding:backup-check` should give the time of the last complete backup.
4. `php artisan schedule:list` should show `wedding:backup` hourly. Confirm the host's cron
   runs `php artisan schedule:run` every minute, then look the next day that the time in
   step 3 has moved on.
5. In the bucket's console, check that it is private and has the rules above.
6. Do the restore test below.

## Restore

Every restore is a dry run until you add `--apply`. None of them replaces a file or row
that exists, and there is no option to. Files are checked against their SHA-256 before the
restored object is created.

```bash
# One file. Without --key it suggests a photo and a video.
php artisan wedding:restore file --key=photos/example.jpg --apply

# Every file the originals bucket has lost. Safe to repeat.
php artisan wedding:restore missing --apply

# Rows the table has lost, from the newest dump.
php artisan wedding:restore rows --apply
```

- If a file has several copies, the command lists them. Choose with `--copy`.
- To replace a bad original, restore the good copy beside it with
  `--as=restore-test/example.jpg`, look at it, remove the bad original by hand, then
  restore to the original key.
- If the newest dump has fewer rows than an earlier one, the command stops and lists them.
  Choose with `--dump`.
- Restore files before rows, so the gallery never lists a photo it cannot show.
- If the database is lost altogether, create the tables first with the app's migrations.

### Restore test

Do this once after the first run, then once a year.

1. `php artisan wedding:restore file` prints the key of one photo and one video.
2. Restore both beside the originals:

   ```bash
   php artisan wedding:restore file --key=photos/example.jpg --as=restore-test/example.jpg --apply
   php artisan wedding:restore file --key=videos/example.mp4 --as=restore-test/example.mp4 --apply
   ```

3. Download both from the originals bucket's console and open them. Then delete the
   `restore-test/` folder there.
4. `php artisan wedding:restore rows` on the server should say it would add 0 rows of the
   number the table has. That proves the dump can be read.
5. For a full test of the rows, use a development checkout with an empty SQLite database,
   never production. Put the backup settings in its `.env`, run
   `php artisan migrate --database=sqlite --no-interaction` with `DB_CONNECTION=sqlite`,
   then `php artisan wedding:restore rows --apply`. Compare the row count, then delete that
   database file: it now holds guests' names and emails.
6. Write the date and result in the private infrastructure notes.
