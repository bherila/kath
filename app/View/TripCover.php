<?php

namespace App\View;

use App\Models\Upload;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A trip's cover, or the image a page shows in shared links. */
final class TripCover
{
    public static function rules(bool $creating): array
    {
        return [
            'cover' => [$creating ? 'prohibited' : 'sometimes', 'nullable', 'array:key,alt,focus'],
            'cover.key' => ['required_with:cover', 'string', 'regex:/^'.Upload::KEY_PATTERN.'$/D'],
            'cover.alt' => ['nullable', 'string', 'max:500'],
            'cover.focus' => ['required_with:cover', Rule::in(['start', 'center', 'end'])],
        ];
    }

    /** Only accept descriptive fields from the form. Resolve image sizes from the library. */
    public static function fromInput(?array $choice): ?array
    {
        if (! $choice) {
            return null;
        }
        $image = Upload::where('kind', 'photo')->where('key', $choice['key'])->first();
        if (! $image?->widths || ! $image->width || ! $image->height) {
            throw ValidationException::withMessages(['cover.key' => 'Choose an available image from the library.']);
        }

        return $image->forBlock() + ['alt' => $choice['alt'] ?? '', 'focus' => $choice['focus']];
    }

    public static function width(array $image): int
    {
        return max(array_filter($image['widths'], fn ($width) => $width <= 1600));
    }

    public static function focus(array $image): string
    {
        $wide = $image['width'] * 2 > $image['height'] * 3;

        return match ($image['focus']) {
            'start' => $wide ? 'Left' : 'Top',
            'end' => $wide ? 'Right' : 'Bottom',
            default => 'Center',
        };
    }

    /** Collect only Photo and Gallery items, in slot order, once per upload. */
    public static function choices(array $tree): array
    {
        $images = [];
        foreach ($tree as $block) {
            if (! is_array($block)) {
                continue;
            }
            $props = $block['props'] ?? [];
            $items = match ($block['type'] ?? null) {
                'Photo' => [$props],
                'Gallery' => $props['photos'] ?? [],
                default => [],
            };
            foreach ($items as $item) {
                $photo = $item['photo'] ?? null;
                if (isset($photo['key'])) {
                    $images[$photo['key']] ??= $photo + ['alt' => $item['alt'] ?? ''];
                }
            }
            if (! $items) {
                $images += self::choices($props ?: $block);
            }
        }

        return $images;
    }
}
