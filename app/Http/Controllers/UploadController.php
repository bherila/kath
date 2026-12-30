<?php

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use App\Uploads\DeliveryCopy;
use App\Uploads\Gpx;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves photos, tracks and attachments. Their addresses are written into published posts, so
 * they stay the same wherever the files are kept.
 */
class UploadController extends Controller
{
    private function delivery(string $path, ?string $filename = null): ?Response
    {
        if (! request()->attributes->get('published_media')) {
            return null;
        }
        $mode = config('filesystems.media_delivery');
        if ($mode === 'application') {
            return null;
        }
        $origin = rtrim((string) config('filesystems.media_public_origin'), '/');
        if ($mode === 'redirect' && $origin !== '') {
            abort_unless(preg_match('~^https://[a-z0-9.-]+$~Di', $origin) && parse_url($origin, PHP_URL_HOST) !== request()->getHost(), 503);

            return redirect()->away($origin.'/'.Site::storagePath(request()->path()), 302, ['Cache-Control' => 'public, max-age=60']);
        }
        if ($mode === 'redirect' && config('filesystems.disks.uploads.driver') === 's3') {
            $options = ['ResponseCacheControl' => 'private, no-store', 'ResponseContentType' => str_ends_with($path, '.webp') ? 'image/webp' : 'application/json'];
            if ($filename !== null) {
                $options['ResponseContentType'] = 'application/octet-stream';
                $options['ResponseContentDisposition'] = 'attachment; filename="download"';
            }

            return redirect()->away(Upload::disk()->temporaryUrl($path, now()->addMinute(), $options), 302, ['Cache-Control' => 'private, no-store']);
        }
        // Direct mode serves published copies at the edge. Fail closed on an origin miss.
        abort($mode === 'direct' ? 404 : 503);
    }

    public function photo(string $key, int $width): Response
    {
        $path = Upload::photoPath($key, $width);
        abort_unless(Upload::disk()->exists($path) && Upload::where(['key' => $key, 'kind' => 'photo'])->whereJsonContains('widths', $width)->exists(), 404);

        return $this->delivery($path) ?? Upload::disk()->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function requireTrack(string $key): void
    {
        abort_unless(Upload::disk()->exists(Upload::trackPath($key)) && Upload::where('kind', 'track')
            ->where(fn ($query) => $query->where('track->hidden->key', $key)->orWhere('track->whole->key', $key))->exists(), 404);
    }

    /** The line and elevations that resources/js/track draws. */
    public function track(string $key): Response
    {
        $this->requireTrack($key);

        return $this->delivery(Upload::trackPath($key)) ?? Upload::disk()->response(Upload::trackPath($key), headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=60',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Written from the line on the map, so it holds nothing the map doesn't show. */
    public function gpx(string $key): Response
    {
        $this->requireTrack($key);
        if (DeliveryCopy::enabled() && ($redirect = $this->delivery(Upload::trackPath($key)))) {
            return $redirect;
        }
        ['lines' => $lines] = json_decode((string) Upload::disk()->get(Upload::trackPath($key)), true, flags: JSON_THROW_ON_ERROR);

        return response(Gpx::write($lines, SiteSettings::read()['name']), headers: [
            'Content-Type' => 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="track.gpx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Always a download, so a file can never act as a page of this site. */
    public function file(string $key): Response
    {
        $upload = Upload::query()->where('kind', 'file')->where('key', $key)->firstOrFail();

        return $this->delivery($upload->filePath(), $upload->name) ?? Upload::disk()->download($upload->filePath(), $upload->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
