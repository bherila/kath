<?php

namespace App\Blocks;

use App\Collections\ChoiceLabels;
use App\Collections\Location;
use App\Collections\Presentation;
use App\Collections\Reader;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use Illuminate\Support\Collection;

/**
 * What List, Map and Progress blocks show for one collection. They all use its published
 * filter, order and card fields, and load the items once however many blocks there are.
 */
final class CollectionView
{
    /** A map or a count covers every match, not only as many as a list shows. */
    private const ALL = 1000;

    private array $design;

    /** @var array<string, array> */
    private array $fields;

    /** @var array<int, Collection<int, CmsItem>> */
    private array $items = [];

    /** @var array<int, array> */
    private array $rows = [];

    /** False until it is needed. */
    private array|null|false $trips = false;

    public function __construct(private readonly CmsCollection $collection, private readonly Reader $reader)
    {
        $this->design = Presentation::current($collection->id);
        $this->fields = array_column($collection->live['fields'], null, 'id');
    }

    /** Empty when readers would see nothing. */
    public function html(array $block, string $heading = '', string $words = ''): string
    {
        return match ($block['type']) {
            'Track' => $this->map($block),
            'Progress' => $this->progress($block, $heading, $words),
            default => $this->list($block, $heading, $words),
        };
    }

    private function list(array $block, string $heading, string $words): string
    {
        $limit = (int) $this->design['limit'];
        $rows = $this->rows($limit);
        if (! $rows) {
            return '';
        }
        if (($block['view'] ?? 'cards') !== 'table') {
            return view('collections.cards', compact('rows', 'heading'))->render();
        }
        $group = $this->groupField($block);
        $columns = [];
        foreach ($this->design['lines'] as $line) {
            $field = $this->fields[$line['field']] ?? null;
            if ($field && ! empty($line['card']) && $line['field'] !== $group && self::isShort($field)) {
                $columns[$line['field']] = $field['label'];
            }
        }

        return view('collections.table', [
            'heading' => $heading, 'columns' => $columns, 'trips' => $this->trips(), 'tripsLabel' => $words !== '' ? $words : 'Trips',
            'groups' => $this->grouped($this->items($limit), array_combine(array_column($rows, 'id'), $rows), $group),
        ])->render();
    }

    private function map(array $block): string
    {
        $field = self::locationField($this->collection, $block['place'] ?? '');
        $places = [];
        $rows = $field === null ? [] : array_column($this->rows(self::ALL), null, 'id');
        foreach ($this->items(self::ALL) as $item) {
            if ($place = Location::parse($item->live['values'][$field] ?? null)) {
                $row = $rows[$item->id];
                $row['parts'] = array_filter($row['parts'], fn (array $part) => $part['field'] !== $field && self::isShort($this->fields[$part['field']]));
                $places[] = $row + ['at' => implode(',', $place), 'trips' => $this->trips()[$item->id] ?? []];
            }
        }

        return $places ? view('collections.map', ['places' => $places, 'height' => $block['height'] ?? 'medium', 'counted' => $this->trips() !== null])->render() : '';
    }

    private function progress(array $block, string $heading, string $words): string
    {
        $items = $this->items(self::ALL);
        $trips = $this->trips();
        if ($trips === null || $items->isEmpty()) {
            return '';
        }
        $count = fn (array $ids): array => ['done' => count(array_intersect_key(array_flip($ids), $trips)), 'all' => count($ids)];
        $ids = $items->pluck('id', 'id')->all();
        $group = $this->groupField($block);

        return view('collections.progress', [
            'heading' => $heading, 'words' => $words !== '' ? $words : 'done', 'total' => $count(array_values($ids)),
            'groups' => $group === null ? [] : array_map($count, $this->grouped($items, $ids, $group)),
        ])->render();
    }

    /**
     * @param  array<int, mixed>  $values  What to group, by item ID
     * @return array<string, list<mixed>> One group with an empty name when there is no field
     */
    private function grouped(Collection $items, array $values, ?string $field): array
    {
        if ($field === null) {
            return ['' => array_values($values)];
        }
        $groups = [];
        foreach ($items as $item) {
            $groups[$item->live['values'][$field] ?? ''][] = $values[$item->id];
        }
        // Choices keep the order they have in the collection. Items without one come last.
        $order = array_flip($this->fields[$field]['options'] ?? []);
        uksort($groups, fn ($a, $b) => [$a === '', $order[$a] ?? 0, $a] <=> [$b === '', $order[$b] ?? 0, $b]);
        $named = [];
        foreach ($groups as $value => $group) {
            $name = $value === '' ? 'Other' : ChoiceLabels::display($this->fields[$field], (string) $value);
            $named[$name] = [...$named[$name] ?? [], ...$group];
        }

        return $named;
    }

    /** The chosen field, unless it was removed after the page was published. */
    private function groupField(array $block): ?string
    {
        $field = $this->fields[$block['group'] ?? ''] ?? null;

        return $field && in_array($field['type'], ['choice', 'text'], true) ? $field['id'] : null;
    }

    /** The chosen field, or the first one that holds a location. */
    public static function locationField(CmsCollection $collection, string $chosen): ?string
    {
        $fields = array_column(array_filter($collection->live['fields'], fn (array $field) => $field['type'] === 'location'), 'id');

        return in_array($chosen, $fields, true) ? $chosen : ($fields[0] ?? null);
    }

    private static function isShort(array $field): bool
    {
        return ! in_array($field['type'], ['image', 'gallery', 'long_text'], true);
    }

    private function items(int $limit): Collection
    {
        return $this->items[$limit] ??= $this->reader->items($this->collection, $this->design, $limit);
    }

    private function rows(int $limit): array
    {
        return $this->rows[$limit] ??= $this->reader->rows($this->collection, $this->items($limit), $this->design, true);
    }

    /** @return array<int, list<Post>>|null Null when trips can't choose these items */
    private function trips(): ?array
    {
        if ($this->trips === false) {
            $this->trips = TripRecords::linksTo($this->collection) ? TripRecords::byItem($this->collection) : null;
        }

        return $this->trips;
    }
}
