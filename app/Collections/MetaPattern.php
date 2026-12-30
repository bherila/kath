<?php

namespace App\Collections;

use Illuminate\Support\Str;

/**
 * Text with fields in it, such as "{Name} · {Elevation} ft".
 *
 * Editors write field names. Saved patterns hold field IDs, so renaming a field is safe.
 */
final class MetaPattern
{
    private const string FIELD = '/\{([^{}]+)\}/u';

    /** Field names to IDs. */
    public static function encode(string $text, array $fields): string
    {
        $names = [];
        foreach ($fields as $field) {
            $names[Str::lower($field['label'])] = $field;
        }
        $byId = array_column($fields, null, 'id');

        return preg_replace_callback(self::FIELD, function (array $match) use ($names, $byId): string {
            $name = trim($match[1]);
            $field = $names[Str::lower($name)] ?? $byId[$name] ?? Fields::error("There is no published field named “{$name}”.");
            if (! self::isText($field)) {
                Fields::error("“{$field['label']}” can’t be used in text.");
            }

            return '{'.$field['id'].'}';
        }, $text);
    }

    /** IDs to current field names, for the form. */
    public static function decode(string $text, array $fields): string
    {
        $byId = array_column($fields, null, 'id');

        return preg_replace_callback(self::FIELD, function (array $match) use ($byId): string {
            $label = $byId[$match[1]]['label'] ?? $match[1];

            // A name that contains a brace cannot be read back.
            return '{'.(strpbrk($label, '{}') === false ? $label : $match[1]).'}';
        }, $text);
    }

    /** @return list<string> Every field that the search and sharing settings depend on */
    public static function uses(array $meta): array
    {
        $ids = array_filter([$meta['image'] ?? null]);
        foreach ([$meta['title'] ?? '', $meta['description'] ?? '', ...array_column($meta['tags'] ?? [], 'content')] as $text) {
            preg_match_all(self::FIELD, $text, $matches);
            array_push($ids, ...$matches[1]);
        }

        return array_values(array_unique($ids));
    }

    /** Leaves out any sentence, or part between ·, | or dashes, that has an empty field. */
    public static function fill(string $pattern, array $values): string
    {
        $pieces = preg_split('/(\s+[·|–—-]\s+|(?<=[.!?])\s+)/u', $pattern, -1, PREG_SPLIT_DELIM_CAPTURE);
        $text = '';
        for ($i = 0; $i < count($pieces); $i += 2) {
            $empty = false;
            $piece = preg_replace_callback(self::FIELD, function (array $match) use ($values, &$empty): string {
                $value = $values[$match[1]] ?? '';
                $empty = $empty || $value === '';

                return $value;
            }, $pieces[$i]);
            if (! $empty && $piece !== '') {
                $text .= ($text === '' ? '' : $pieces[$i - 1]).$piece;
            }
        }

        return Str::squish($text);
    }

    public static function isText(array $field): bool
    {
        return ! in_array($field['type'], ['image', 'gallery', 'file'], true);
    }
}
