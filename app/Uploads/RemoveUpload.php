<?php

namespace App\Uploads;

use App\Models\Site;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

final class RemoveUpload
{
    /** Stop new uses before removing any bytes. Disk and CDN operations are retryable after commit. */
    public function retire(Upload $upload, bool $history): Upload
    {
        return DB::transaction(function () use ($upload, $history): Upload {
            $current = Upload::query()->lockForUpdate()->findOrFail($upload->id);
            $uses = MediaUsage::scan($current)->forUpload($current);
            if (array_filter($uses, fn (array $use) => ! $use['history'])) {
                throw ValidationException::withMessages(['media' => 'Remove every live and draft use before deleting this upload.']);
            }
            if ($uses && ! $history) {
                throw ValidationException::withMessages(['history' => 'Review the earlier versions that use this upload before deleting it.']);
            }
            $current->delete();

            return $current;
        }, 3);
    }

    public static function configured(): bool
    {
        return filled(config('services.cloudflare.zone')) && filled(config('services.cloudflare.token'));
    }

    public function cleanup(Upload $upload): string
    {
        abort_unless($upload->trashed() && ! $upload->purged_at, 404);
        $paths = $urls = [];
        if ($upload->kind === 'photo') {
            foreach ($upload->widths as $width) {
                $paths[] = Upload::photoPath($upload->key, $width);
                $urls[] = "/media/{$upload->key}/{$width}.webp";
            }
        } elseif ($upload->kind === 'track') {
            foreach (array_filter($upload->track) as $variant) {
                $paths[] = Upload::trackPath($variant['key']);
                $urls[] = "/tracks/{$variant['key']}.json";
                $urls[] = "/tracks/{$variant['key']}.gpx";
            }
        } else {
            $paths[] = $upload->filePath();
            $urls[] = "/files/{$upload->key}";
        }

        try {
            if (DeliveryCopy::enabled()) {
                $copies = array_map(fn (string $url) => Site::storagePath(ltrim($url, '/')), $urls);
                if (! Storage::disk('delivery')->delete($copies)) {
                    return 'Public copy cleanup is incomplete. Retry cleanup.';
                }
            }
            if (! Upload::disk()->delete($paths)) {
                return 'Disk cleanup is incomplete. Retry cleanup.';
            }
        } catch (Throwable) {
            return 'Disk cleanup is incomplete. Retry cleanup.';
        }

        if (! self::configured()) {
            return 'Deleted from storage. Configure Cloudflare and retry cleanup to clear cached copies.';
        }

        // Trust the configured public origin only. Never build purge requests from the request host.
        $origin = Site::urlRoot();
        $targets = array_map(fn (string $path) => $origin.$path, $urls);
        $cdn = rtrim((string) config('filesystems.media_public_origin'), '/');
        if (DeliveryCopy::enabled() && $cdn !== '') {
            foreach ($urls as $url) {
                $targets[] = $cdn.'/'.Site::storagePath(ltrim($url, '/'));
            }
        }
        $zone = config('services.cloudflare.zone');
        try {
            $response = Http::withToken(config('services.cloudflare.token'))->withoutRedirecting()
                ->connectTimeout(3)->timeout(8)->post("https://api.cloudflare.com/client/v4/zones/{$zone}/purge_cache", [
                    'files' => $targets,
                ]);
            if (! $response->successful() || $response->json('success') !== true) {
                return 'Deleted from storage. Cloudflare could not confirm the purge. Retry cleanup.';
            }
        } catch (Throwable) {
            return 'Deleted from storage. Cloudflare could not confirm the purge. Retry cleanup.';
        }

        // Retain the retired keys so a stale form or history restoration cannot bring them back.
        $upload->forceFill(['purged_at' => now(), 'name' => '', 'user_id' => null, 'size' => 0,
            'track' => $upload->track ? array_map(fn (?array $part) => $part ? ['key' => $part['key']] : null, $upload->track) : null,
        ])->save();

        return 'Deleted from storage and cleared from Cloudflare. Readers may still have local copies.';
    }
}
