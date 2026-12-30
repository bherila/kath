<?php

namespace App\Collections;

use Illuminate\Support\Str;

/** Describes an item in search results and shared links, using only what its page shows. */
final class ItemSummary
{
    /** The first long text, or the short facts together when there is none. */
    public static function text(array $row): string
    {
        $facts = [];
        foreach ($row['parts'] as $part) {
            $text = self::plain($part['content']);
            if (isset($part['content'][0]['markdown'])) {
                return Str::limit($text, 200, '…', preserveWords: true);
            }
            if ($text !== '') {
                $facts[] = trim($part['before'].$text.$part['after']);
            }
        }

        return Str::limit(implode(' · ', $facts), 200, '…', preserveWords: true);
    }

    /** One field without its formatting. Empty for an image. */
    public static function plain(array $content): string
    {
        $markdown = $content[0]['markdown'] ?? null;

        return Str::squish($markdown === null
            ? implode(', ', array_column($content, 'text'))
            : html_entity_decode(strip_tags($markdown), ENT_QUOTES | ENT_HTML5));
    }

    public static function image(array $row): ?array
    {
        foreach ($row['parts'] as $part) {
            if (isset($part['content'][0]['image'])) {
                return $part['content'][0]['image'];
            }
        }

        return null;
    }
}
