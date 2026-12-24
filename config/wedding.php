<?php

return [

    // Set only after the Event instance has adopted the existing media.
    // Retires legacy routes and disables legacy maintenance mutations.
    'external_url' => env('WEDDING_EXTERNAL_URL'),
    'migration_frozen' => (bool) env('WEDDING_MIGRATION_FROZEN', false),

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Originals and client-generated derivatives go to `disk`; the s3-hls
    | transcoder scans only `video_prefix` there and writes HLS output to
    | `hls_disk`. Photos and derivatives stay outside the video prefix so the
    | transcoder never sees them.
    |
    */

    'disk' => env('WEDDING_DISK', 'r2'),
    'hls_disk' => env('WEDDING_HLS_DISK', 'r2_hls'),

    'video_prefix' => 'videos',
    'photo_prefix' => 'photos',
    'derived_prefix' => 'derived',

    // Object key of the ceremony video on `disk`. Must sit under video_prefix
    // so the transcoder picks it up.
    'ceremony_source_key' => env('WEDDING_CEREMONY_SOURCE_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Upload policy
    |--------------------------------------------------------------------------
    */

    'max_bytes' => [
        'photo' => (int) env('WEDDING_MAX_PHOTO_BYTES', 50 * 1024 * 1024),
        'video' => (int) env('WEDDING_MAX_VIDEO_BYTES', 5 * 1024 * 1024 * 1024),
        // Client-generated JPEG derivatives (separate presigned PUTs, so their
        // size is enforced on completion).
        'thumbnail' => 5 * 1024 * 1024,
        'display' => 15 * 1024 * 1024,
    ],

    'mime_types' => [
        'photo' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/heic', 'image/heif', 'image/avif'],
        'video' => ['video/mp4', 'video/quicktime', 'video/webm', 'video/3gpp', 'video/x-m4v'],
    ],

    // Where the wedding happened (the Denver area). A photo whose camera
    // recorded no time-zone offset is placed in the timeline as local time
    // here, and capture times are shown in this zone.
    'event_timezone' => env('WEDDING_EVENT_TIMEZONE', 'America/Denver'),

    // Daily byte quotas, reserved at presign time (each presigned PUT is bound
    // to its declared size). They can't be reset by re-entering an email: one
    // is global, the other per client IP — generous, since a whole venue may
    // share one Wi-Fi address. Days run midnight to midnight in `timezone`.
    'daily_quota' => [
        'timezone' => 'America/Los_Angeles',
        'total_bytes' => (int) env('WEDDING_DAILY_QUOTA_BYTES', 100 * 1024 ** 3),
        'per_ip_bytes' => (int) env('WEDDING_DAILY_QUOTA_PER_IP_BYTES', 25 * 1024 ** 3),
    ],

    // A pending (not yet completed) upload holds its file hash against other
    // guests' duplicates only this long, so an abandoned upload can't block a
    // file forever.
    'pending_hold_hours' => 24,

    'upload_url_ttl' => 30,
    'view_url_ttl' => 60,

    'multipart' => [
        // Videos from this size upload in parts: a dropped connection retries
        // one part, and a reload resumes from the last finished one.
        'threshold_bytes' => (int) env('WEDDING_MULTIPART_THRESHOLD_BYTES', 32 * 1024 * 1024),
        'part_size_bytes' => (int) env('WEDDING_MULTIPART_PART_SIZE_BYTES', 16 * 1024 * 1024),
        'url_ttl' => 30,
        'max_parts' => 10_000,
    ],

    // Near-identical photos (Hamming distance over the 256-bit blockhash, at
    // the best-matching orientation) are collapsed to their best copy.
    // Run `wedding:recluster-photos` after changing it.
    'perceptual_duplicate_distance' => 10,

    'gallery_page_size' => 30,

    /*
    |--------------------------------------------------------------------------
    | Backup
    |--------------------------------------------------------------------------
    |
    | One-way, additive copy of `disk` plus a dump of wedding_uploads to the
    | `wedding_backup` disk. See docs/wedding-backup.md. It keeps running while
    | the hub is frozen or retired: it only reads the originals.
    |
    */

    'backup' => [
        'enabled' => (bool) env('WEDDING_BACKUP_ENABLED', false),
        'disk' => 'wedding_backup',
        // A run starts no new file after this long; the next run carries on.
        'max_run_minutes' => (int) env('WEDDING_BACKUP_MAX_RUN_MINUTES', 20),
        // Alert when no run has completed for this long.
        'max_age_hours' => (int) env('WEDDING_BACKUP_MAX_AGE_HOURS', 26),
        // Must match the lifecycle rule that expires db/ in the backup bucket:
        // the app cannot delete there, it only alerts if the rule isn't working.
        'dump_retention_days' => (int) env('WEDDING_BACKUP_DUMP_RETENTION_DAYS', 90),
        // Log channel (config/logging.php) that also gets alerts, e.g. "slack".
        // Alerts always go to the default log.
        'alert_channel' => env('WEDDING_BACKUP_ALERT_CHANNEL'),
    ],

];
