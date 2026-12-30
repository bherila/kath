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
            if (isset($part['content'][0]['markdown'])) {
                $text = html_entity_decode(strip_tags($part['content'][0]['markdown']), ENT_QUOTES | ENT_HTML5);

                return Str::limit(Str::squish($text), 200, '…', preserveWords: true);
            }
            if (isset($part['content'][0]['text'])) {
                $facts[] = trim($part['before'].implode(', ', array_column($part['content'], 'text')).$part['after']);
            }
        }

        return Str::limit(implode(' · ', $facts), 200, '…', preserveWords: true);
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
