<?php

namespace App\Uploads;

use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The delivery disk contains only copies addressed by a current publication. */
final class DeliveryCopy
{
    public static function enabled(): bool
    {
        return config('filesystems.media_delivery') === 'direct' || (config('filesystems.media_delivery') === 'redirect' && filled(config('filesystems.media_public_origin')));
    }

    public static function sync(array $keys): void
    {
        if (! $keys || ! self::enabled()) {
            return;
        }
        $records = Upload::withTrashed()->whereIn('key', $keys)->orWhereIn('track->hidden->key', $keys)->orWhereIn('track->whole->key', $keys)->get();
        $active = DB::table('published_media')->where('site_id', Site::currentId())->whereIn('asset', $keys)->pluck('asset')->all();
        $active[] = SiteSettings::previewKey();
        foreach ($records as $upload) {
            foreach (self::files($upload) as $asset => $variants) {
                if (! in_array($asset, $keys, true)) {
                    continue;
                }
                foreach ($variants as $destination => [$path,$type,$download]) {
                    $target = Site::storagePath($destination);
                    $disk = Storage::disk('delivery');
                    if ($upload->trashed() || ! in_array($asset, $active, true)) {
                        $disk->delete($target);

                        continue;
                    }
                    $headers = ['ContentType' => $type, 'CacheControl' => 'public, max-age=60'];
                    if ($download) {
                        $headers['ContentDisposition'] = 'attachment';
                    }
                    $content = $path === null ? Gpx::write(json_decode(Upload::disk()->get(Upload::trackPath($asset)), true, flags: JSON_THROW_ON_ERROR)['lines'], SiteSettings::read()['name']) : Upload::disk()->readStream($path);
                    try {
                        if (! $disk->put($target, $content, $headers)) {
                            throw new \RuntimeException('Media export failed.');
                        }
                    } finally {
                        if (is_resource($content)) {
                            fclose($content);
                        }
                    }
                }
            }
        }
    }

    private static function files(Upload $upload): array
    {
        $files = [];
        if ($upload->kind === 'photo') {
            foreach ($upload->widths as $width) {
                $files[$upload->key]["media/{$upload->key}/$width.webp"] = [Upload::photoPath($upload->key, $width), 'image/webp', false];
            }
        } elseif ($upload->kind === 'track') {
            foreach (array_filter($upload->track) as $variant) {
                $key = $variant['key'];
                $files[$key] = ["tracks/$key.json" => [Upload::trackPath($key), 'application/json', false], "tracks/$key.gpx" => [null, 'application/gpx+xml', true]];
            }
        } else {
            $files[$upload->key]["files/{$upload->key}"] = [$upload->filePath(), 'application/octet-stream', true];
        }

        return $files;
    }

    public static function schedule(array $keys): void
    {
        if (! self::enabled()) {
            return;
        }
        $keys = array_values(array_unique(array_filter($keys)));
        if (! $keys) {
            return;
        }
        $site = Site::currentId();
        foreach ($keys as $asset) {
            DB::table('media_exports')->updateOrInsert(['site_id' => $site, 'asset' => $asset], ['token' => (string) Str::uuid()]);
        }
        DB::afterCommit(fn () => Site::available()->find($site)?->run(fn () => self::drain($keys)));
    }

    public static function drain(?array $keys = null): void
    {
        $site = Site::currentId();
        $lock = Cache::lock('media-export-'.$site, 600);
        $lock->get(function () use ($site, $keys): void {
            $pending = DB::table('media_exports')->where('site_id', $site)->when($keys, fn ($q) => $q->whereIn('asset', $keys))->orderBy('asset');
            foreach ($pending->lazyById(80, 'asset')->chunk(80) as $batch) {
                try {
                    self::sync($batch->pluck('asset')->all());
                    DB::table('media_exports')->where('site_id', $site)->whereIn('token', $batch->pluck('token'))->delete();
                } catch (\Throwable $error) {
                    report($error);
                }
            }
        });
    }
}
