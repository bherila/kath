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
            $field = $byId[$name] ?? $names[Str::lower($name)] ?? Fields::error("There is no published field named “{$name}”.");
            if (! self::isText($field)) {
                Fields::error("“{$field['label']}” can’t be used in text.");
            }

            return '{'.$field['id'].'}';
        }, $text);
    }

    /** IDs to current field names, for the form. */
    public static function decode(string $text, array $fields): string
    {
        $labels = array_map(strval(...), array_column($fields, 'label', 'id'));
        $names = array_count_values(array_map(Str::lower(...), $labels));

        return preg_replace_callback(self::FIELD, function (array $match) use ($labels, $names): string {
            $label = $labels[$match[1]] ?? $match[1];
            // Keep the ID when its name could not be read back.
            $clear = strpbrk($label, '{}') === false && ! isset($labels[$label]) && ($names[Str::lower($label)] ?? 0) === 1;

            return '{'.($clear ? $label : $match[1]).'}';
        }, $text);
    }

    /** @return list<string> Every field that the search and sharing settings depend on */
    public static function uses(array $meta): array
    {
        $ids = array_filter([$meta['image'] ?? null]);
        array_push($ids, ...array_filter(self::ids(...self::texts($meta)), fn (string $id) => ! str_starts_with($id, 'site.')));

        return array_values(array_unique($ids));
    }

    /** @return list<string> Every text in the search and sharing settings */
    public static function texts(array $meta): array
    {
        return [$meta['title'] ?? '', $meta['description'] ?? '', ...array_column($meta['tags'] ?? [], 'content')];
    }

    /** @return list<string> */
    public static function ids(string ...$texts): array
    {
        $ids = [];
        foreach ($texts as $text) {
            preg_match_all(self::FIELD, $text, $matches);
            array_push($ids, ...$matches[1]);
        }

        return array_values(array_unique($ids));
    }

    /** Unlike fill, this keeps the words around an empty field. */
    public static function replace(string $text, array $values): string
    {
        return preg_replace_callback(self::FIELD, fn (array $match): string => $values[$match[1]] ?? $match[0], $text);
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
        return ! in_array($field['type'], ['image', 'gallery', 'file', 'location', 'track'], true);
    }
}
