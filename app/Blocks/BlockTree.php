<?php

namespace App\Blocks;

use App\Layouts\Layout;
use App\Models\LayoutPart;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Checks a post's blocks against resources/js/editor/blocks.json, which the visual
 * editor reads too. A new block type needs an entry there and a React component.
 */
final class BlockTree
{
    /** @var array<string, array{label: string, preset?: list<string>, fields: array<string, array<string, mixed>>}>|null */
    private static ?array $definitions = null;

    /** @var array<string, true> */
    private array $listIds = [];

    /** @param Collection<string, Upload> $uploads Every upload these blocks use, by key */
    private function __construct(private readonly Collection $uploads) {}

    /**
     * Returns the blocks with only known fields kept.
     *
     * @param  array<mixed>  $blocks
     * @return list<array{type: string, props: array<string, mixed>}>
     *
     * @throws InvalidArgumentException with a message fit to show an editor
     */
    public static function clean(array $blocks): array
    {
        $keys = [];
        array_walk_recursive($blocks, function (mixed $value, int|string $name) use (&$keys): void {
            if ($name === 'key' && is_string($value)) {
                $keys[] = $value;
            }
        });
        $uploads = $keys === [] ? collect() : Upload::query()->whereIn('key', array_unique($keys))->get()->keyBy('key');

        $clean = (new self($uploads))->blocks($blocks);
        CollectionLists::check($clean);
        $components = array_unique(array_filter(Layout::bindings($clean)));
        if ($components && LayoutPart::where('kind', 'component')->whereNotNull('published')->whereKey($components)->count() !== count($components)) {
            throw new InvalidArgumentException('Choose an available shared component from this site.');
        }

        return $clean;
    }

    /**
     * Nesting is bounded because blocks.json never lets a type contain itself, and
     * each slot's list is checked before the slot is read.
     *
     * @param  array<mixed>  $blocks
     * @param  list<string>|null  $allowed  Block types accepted here; null accepts any
     * @return list<array{type: string, props: array<string, mixed>}>
     */
    private function blocks(array $blocks, ?array $allowed = null): array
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

            if (in_array($type, [...TripLists::TYPES, 'SharedPart'], true) || CollectionLists::isBound($type, $props)) {
                if (isset($this->listIds[$id])) {
                    throw new InvalidArgumentException('Each post list needs its own block ID.');
                }
                $this->listIds[$id] = true;
            }

            $values = ['id' => $id];
            foreach ($definition['fields'] as $name => $field) {
                $values[$name] = $this->value($props[$name] ?? null, $field, $definition['label']);
            }
            $clean[] = ['type' => $type, 'props' => $values];
        }

        return $clean;
    }

    /** @param array<string, mixed> $field */
    private function value(mixed $value, array $field, string $block): mixed
    {
        $where = "{$block}, {$field['label']}";

        switch ($field['type']) {
            case 'slot':
                if ($value !== null && ! is_array($value)) {
                    throw new InvalidArgumentException("{$where}: this can only hold blocks.");
                }

                return $this->blocks($value ?? [], $field['allow']);

            case 'photo':
            case 'file':
            case 'track':
                return $value === null ? null : $this->upload($value, $field['type'], $where);

            case 'photos':
                if ($value !== null && (! is_array($value) || count($value) > $field['max'])) {
                    throw new InvalidArgumentException("{$where}: choose up to {$field['max']} photos.");
                }

                return array_map(fn (mixed $item): array => [
                    'photo' => $this->upload($item['photo'] ?? null, 'photo', $where),
                    'alt' => $this->text($item['alt'] ?? null, $field['textMax'], $where),
                    'caption' => $this->text($item['caption'] ?? null, $field['textMax'], $where),
                    ...$this->focus($item['focus'] ?? null, $field['focus']),
                ], array_values($value ?? []));

            case 'trips':
                $value ??= [];
                if (! is_array($value) || ! array_is_list($value) || count($value) > $field['max']) {
                    throw new InvalidArgumentException("{$where}: choose up to {$field['max']} trips.");
                }
                foreach ($value as $id) {
                    if (! is_string($id) || ! preg_match('/^[1-9][0-9]{0,17}$/D', $id)) {
                        throw new InvalidArgumentException("{$where}: choose trips from the list.");
                    }
                }
                if (count(array_unique($value)) !== count($value)) {
                    throw new InvalidArgumentException("{$where}: choose each trip once.");
                }

                return $value;

            case 'collection':
            case 'component':
                if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match('/^[1-9][0-9]{0,17}$/D', $value))) {
                    throw new InvalidArgumentException('Choose a shared component from this site.');
                }

                return $value ?? '';

            case 'collection-field':
                if ($value !== null && $value !== '' && (! is_string($value) || ! preg_match('/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $value))) {
                    throw new InvalidArgumentException("{$where}: choose a field from the list.");
                }

                return $value ?? '';

            case 'category':
                if ($value !== null && $value !== '' && (! is_string($value) || ! array_key_exists($value, SiteSettings::categories()))) {
                    throw new InvalidArgumentException("{$where}: choose a category from the list.");
                }

                return $value ?? '';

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
                return $this->text($value, $field['max'], $where);
        }
    }

    /** @param list<string> $positions
     * @return array{focus?:string}
     */
    private function focus(mixed $value, array $positions): array
    {
        if ($value === null || $value === 'center') {
            return [];
        }
        if (! in_array($value, $positions, true)) {
            throw new InvalidArgumentException('Choose a focal point on the photo.');
        }

        return ['focus' => $value];
    }

    private function text(mixed $value, int $max, string $where): string
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidArgumentException("{$where}: enter text.");
        }
        if (mb_strlen($value ?? '') > $max) {
            throw new InvalidArgumentException("{$where}: keep it under {$max} characters.");
        }

        return $value ?? '';
    }

    /**
     * What the site knows about an upload, whatever the browser said about it.
     *
     * @return array<string, mixed>
     */
    private function upload(mixed $value, string $kind, string $where): array
    {
        $key = is_array($value) ? ($value['key'] ?? null) : null;
        $upload = is_string($key) ? $this->uploads->get($key) : null;
        if ($upload?->kind !== $kind) {
            throw new InvalidArgumentException("{$where}: this {$kind} is not on the site. Upload it again.");
        }

        return $upload->forBlock();
    }

    /** @return array<string, list<string>> Only explicitly designated display choices. */
    public static function presetChoices(string $type): array
    {
        $definition = self::definitions()[$type] ?? [];
        $choices = [];
        foreach ($definition['preset'] ?? [] as $name) {
            $choices[$name] = array_column($definition['fields'][$name]['options'], 'value');
        }

        return $choices;
    }

    /** @return array<string, array{label: string, preset?: list<string>, fields: array<string, array<string, mixed>>}> */
    private static function definitions(): array
    {
        return self::$definitions ??= json_decode(
            (string) file_get_contents(resource_path('js/editor/blocks.json')),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}
