# Media library

Editors can search **Media** by filename, narrow the results to photos, files or tracks, and select **Unused only**. A saved draft, published page, earlier version or the default preview image counts as a use. Open an item to follow the links to those uses.

In a Photo, Gallery, File or Track block choose **From library**. Selecting a result reuses the stored key. It does not make another copy. Write a photo description for each use. Older photos may have the generic name `photo.jpg`. New photos use the selected filename with a JPEG extension for search, while only the resized WebP copies are stored. The library uses icons for attachments and tracks. It never draws a route or shows its location.

## Removing an upload

Remove current references and publish the changes before deleting. The server rechecks current uses at confirmation and serializes removal with draft saves, publication, HTML refreshes and restoration. If only earlier versions still use an upload, review each link before confirming. Deletion prevents those versions from being restored as written. The preview remains available with missing media.

Deletion is permanent. There is no trash folder. The application takes the upload offline, removes every file from the uploads disk and requests a purge of the published URLs. Readers’ browsers may retain downloaded copies. The library retains retired keys to reject stale references.

## Cache configuration and recovery

Set `APP_URL` to the canonical public HTTPS origin. Configure `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_PURGE_TOKEN` on the server only. Use a token limited to cache purge for that zone and refresh the application configuration cache after changes. The [Cloudflare purge API](https://developers.cloudflare.com/api/resources/cache/methods/purge/) receives only the canonical file URLs. If custom cache keys or alternate origins are in use, clear those variants separately.

If storage cleanup or the purge fails, the item remains offline and appears under **Cleanup pending**. Without Cloudflare configuration, origin files are removed but edge copies can remain accessible. Configure the credentials or fix storage access and choose **Retry cleanup**. The operation safely retries missing files and requires a successful API acknowledgement before clearing the pending entry.
