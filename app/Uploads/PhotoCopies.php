<?php

namespace App\Uploads;

use GdImage;
use InvalidArgumentException;

/**
 * Turns an uploaded photo into WebP copies of several widths. Drawing each copy afresh
 * leaves behind everything but the picture, including where it was taken.
 */
final class PhotoCopies
{
    /** The longest side accepted. The editor shrinks photos to this before sending them. */
    public const MAX_SIDE = 2560;

    private const WIDTHS = [480, 960, 1600];

    private const QUALITY = 82;

    /**
     * @return array{width: int, height: int, copies: array<int, string>} WebP data by width, smallest first
     *
     * @throws InvalidArgumentException if the file is not a readable photo
     */
    public static function make(string $path): array
    {
        $photo = @imagecreatefromstring((string) file_get_contents($path));
        if (! $photo instanceof GdImage) {
            throw new InvalidArgumentException('That photo could not be read. Try saving it as a JPEG first.');
        }
        $width = imagesx($photo);
        $height = imagesy($photo);

        $copies = [];
        foreach ([...array_filter(self::WIDTHS, fn (int $candidate): bool => $candidate < $width), $width] as $copyWidth) {
            $copies[$copyWidth] = self::copy($photo, $copyWidth, max(1, (int) round($height * $copyWidth / $width)));
        }

        return ['width' => $width, 'height' => $height, 'copies' => $copies];
    }

    private static function copy(GdImage $photo, int $width, int $height): string
    {
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $photo, 0, 0, 0, 0, $width, $height, imagesx($photo), imagesy($photo));

        ob_start();
        imagewebp($copy, null, self::QUALITY);

        return (string) ob_get_clean();
    }
}
