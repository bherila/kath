<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves photos and attachments. Their addresses are written into published posts, so
 * they stay the same wherever the files are kept.
 */
class UploadController extends Controller
{
    public function photo(string $key, int $width): StreamedResponse
    {
        $path = Upload::photoPath($key, $width);
        abort_unless(Upload::disk()->exists($path), 404);

        return Upload::disk()->response($path, headers: [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'public, max-age=31536000, immutable',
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
