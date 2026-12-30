# Media library

Editors can search **Media** by filename, narrow the results to photos, files or tracks, and select **Unused only**. A saved draft, published page, earlier version or the default preview image counts as a use. Open an item to follow the links to those uses.

In an Image + text, Gallery, File or Track block choose **From library**. Selecting a result reuses the stored key. It does not make another copy. Write a photo description for each use. Older photos may have the generic name `photo.jpg`. New photos use the selected filename with a JPEG extension for search, while only the resized WebP copies are stored. The library uses icons for attachments and tracks. It never draws a route or shows its location.

## Trip covers

Open **Details** on an existing trip. Under **Cover image**, choose an image from the draft, search the library or upload one. The editor copies the first description from the trip. Check it describes what readers will see in the 3:2 crop and use **Keep in view** to adjust the framing. **Remove** keeps the image in the library. **Undo** returns to the published cover.

Save the draft, review the thumbnails, then publish. Covers appear above the text on trip cards and in shared link previews. The story itself stays unchanged. Cards without a cover remain text-only and shared links fall back to the default preview in Settings. Other sites may crop or cache the preview independently.

Live and draft covers prevent deletion. Earlier versions retain their own choices, including an explicit removal. Restoring a version saved before covers were introduced keeps the current draft cover. Only a published use or the site's current preview image grants public access. Editors can preview other files privately.

## Removing an upload

Remove current references and publish the changes before deleting. The server rechecks current uses at confirmation and serializes removal with draft saves, publication, HTML refreshes and restoration. If only earlier versions still use an upload, review each link before confirming. Deletion prevents those versions from being restored as written. The preview remains available with missing media.

Deletion is permanent. There is no trash folder. The application takes the upload offline, removes every file from the uploads disk and requests a purge of the published URLs. Readers’ browsers may retain downloaded copies. The library retains retired keys to reject stale references.

## Storage and delivery

Readers use the same `/media`, `/tracks` and `/files` URLs in every mode. Keep the
uploads disk private. `MEDIA_STORAGE=local` uses `storage/app/uploads/sites/{id}`.
For `s3`, configure the bucket and region and give the application access to
its objects. When switching disks, copy and verify the entire private inventory
before cutover. These settings apply to the whole installation.

| MEDIA_DELIVERY | MEDIA_PUBLIC_ORIGIN | Public requests |
|---|---|---|
| `application` (default) | Empty | Laravel streams the selected variant. |
| `redirect` | Empty, S3 only | Laravel returns a private, uncached 302 with a one-minute signed URL. Generated GPX downloads still use Laravel. |
| `redirect` | A separate HTTPS origin, such as `https://assets.example.test` | Laravel returns a 302 to the published copy. |
| `direct` | Empty | Configure the web server or edge to serve published copies on the original URLs. |

For the last two modes, expose only `storage/app/published` or the bucket's
`published/` prefix. The remainder of a public copy's path is
`sites/{id}/{canonical path without leading slash}`. In direct mode map each
verified hostname to its own fixed site ID. On a miss, forward authenticated
preview requests to the application without caching them. Never fall back to
the private disk. Use the hostname in cache keys. Serve file attachments as
downloads with content sniffing disabled. For cross-origin track JSON, allow
GET requests from each relevant site origin. Verify the final response headers
and that map previews work before opening traffic.

For a planned cutover, pause public traffic, apply configuration and run
`php artisan media:sync --all`. Check for zero pending changes. Test a public file,
a private draft, withdrawal of the last public use and a file from a different
site. Run the Laravel scheduler every minute so `media:sync` retries failed copies
and removals. Monitor pending changes. A failed removal can leave a public copy
available until retry. Retire old public copies and purge caches when changing modes
or disabling a domain. Never serve an unselected route from a track block.

## Cache configuration and recovery

Set `APP_URL` to the canonical public HTTPS origin. Configure `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_PURGE_TOKEN` on the server only. Use a token limited to cache purge for that zone and refresh the application configuration cache after changes. The [Cloudflare purge API](https://developers.cloudflare.com/api/resources/cache/methods/purge/) receives canonical URLs and any configured delivery URLs. If custom cache keys or alternate origins are in use, clear those variants separately.

If storage cleanup or the purge fails, the item remains offline and appears under **Cleanup pending**. Without Cloudflare configuration, origin files are removed but edge copies can remain accessible. Configure the credentials or fix storage access and choose **Retry cleanup**. The operation safely retries missing files and requires a successful API acknowledgement before clearing the pending entry.
