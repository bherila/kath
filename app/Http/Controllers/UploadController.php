<?php

namespace App\Http\Controllers;

use App\Models\SiteSettings;
use App\Models\Upload;
use App\Uploads\Gpx;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves photos, tracks and attachments. Their addresses are written into published posts, so
 * they stay the same wherever the files are kept.
 */
class UploadController extends Controller
{
    public function photo(string $key, int $width): StreamedResponse
    {
        $path = Upload::photoPath($key, $width);
        abort_unless(Upload::disk()->exists($path) && Upload::where('key', $key)->exists(), 404);

        return Upload::disk()->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function requireTrack(string $key): void
    {
        abort_unless(Upload::disk()->exists(Upload::trackPath($key)) && Upload::where('kind', 'track')
            ->where(fn ($query) => $query->where('track->hidden->key', $key)->orWhere('track->whole->key', $key))->exists(), 404);
    }

    /** The line and elevations that resources/js/track draws. */
    public function track(string $key): StreamedResponse
    {
        $this->requireTrack($key);

        return Upload::disk()->response(Upload::trackPath($key), headers: [
            'Content-Type' => 'application/json',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Written from the line on the map, so it holds nothing the map doesn't show. */
    public function gpx(string $key): Response
    {
        $this->requireTrack($key);
        ['lines' => $lines] = json_decode((string) Upload::disk()->get(Upload::trackPath($key)), true, flags: JSON_THROW_ON_ERROR);

        return response(Gpx::write($lines, SiteSettings::read()['name']), headers: [
            'Content-Type' => 'application/gpx+xml',
            'Content-Disposition' => 'attachment; filename="track.gpx"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Always a download, so a file can never act as a page of this site. */
    public function file(string $key): StreamedResponse
    {
        $upload = Upload::query()->where('kind', 'file')->where('key', $key)->firstOrFail();

        return Upload::disk()->download($upload->filePath(), $upload->name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
