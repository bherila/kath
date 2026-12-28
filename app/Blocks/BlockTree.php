<?php

namespace App\Blocks;

use InvalidArgumentException;

/**
 * Checks a post's blocks against resources/js/editor/blocks.json, which the visual
 * editor reads too. A new block type needs an entry there and a React component.
 */
final class BlockTree
{
    /** @var array<string, array{label: string, fields: array<string, array<string, mixed>>}>|null */
    private static ?array $definitions = null;

    /**
     * Returns the blocks with only known fields kept.
     *
     * Nesting is bounded because blocks.json never lets a type contain itself, and
     * each slot's list is checked before the slot is read.
     *
     * @param  array<mixed>  $blocks
     * @param  list<string>|null  $allowed  Block types accepted here; null accepts any
     * @return list<array{type: string, props: array<string, mixed>}>
     *
     * @throws InvalidArgumentException with a message fit to show an editor
     */
    public static function clean(array $blocks, ?array $allowed = null): array
    {
        $clean = [];
        foreach ($blocks as $block) {
            $type = is_array($block) ? ($block['type'] ?? null) : null;
            $definition = is_string($type) ? (self::definitions()[$type] ?? null) : null;
            $props = $block['props'] ?? null;
            if ($definition === null || ! is_array($props)) {
                throw new InvalidArgumentException('The post contains a block this site does not know.');
            }
            if ($allowed !== null && ! in_array($type, $allowed, true)) {
                throw new InvalidArgumentException("A “{$definition['label']}” block can’t go there.");
            }
            $id = $props['id'] ?? null;
            if (! is_string($id) || preg_match('/^[\w-]{1,100}$/D', $id) !== 1) {
                throw new InvalidArgumentException('A block is missing its ID.');
            }

            $values = ['id' => $id];
            foreach ($definition['fields'] as $name => $field) {
                $values[$name] = self::value($props[$name] ?? null, $field, $definition['label']);
            }
            $clean[] = ['type' => $type, 'props' => $values];
        }

        return $clean;
    }

    /** @param array<string, mixed> $field */
    private static function value(mixed $value, array $field, string $block): mixed
    {
        $where = "{$block}, {$field['label']}";

        switch ($field['type']) {
            case 'slot':
                if ($value !== null && ! is_array($value)) {
                    throw new InvalidArgumentException("{$where}: this can only hold blocks.");
                }

                return self::clean($value ?? [], $field['allow']);

            case 'select':
            case 'radio':
                $options = array_column($field['options'], 'value');
                if ($value !== null && ! in_array($value, $options, true)) {
                    throw new InvalidArgumentException("{$where}: choose one of the options.");
                }

                return $value ?? $options[0];

            case 'number':
                if ($value === null || $value === '') {
                    return null;
                }
                if ((! is_int($value) && ! is_float($value)) || $value < $field['min'] || $value > $field['max']) {
                    throw new InvalidArgumentException("{$where}: enter a number from {$field['min']} to {$field['max']}.");
                }

                return $value;

            default:
                if ($value !== null && ! is_string($value)) {
                    throw new InvalidArgumentException("{$where}: enter text.");
                }
                if (mb_strlen($value ?? '') > $field['max']) {
                    throw new InvalidArgumentException("{$where}: keep it under {$field['max']} characters.");
                }

                return $value ?? '';
        }
    }

    /** @return array<string, array{label: string, fields: array<string, array<string, mixed>>}> */
    private static function definitions(): array
    {
        return self::$definitions ??= json_decode(
            (string) file_get_contents(resource_path('js/editor/blocks.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
