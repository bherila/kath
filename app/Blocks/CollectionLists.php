<?php

namespace App\Blocks;

use App\Collections\Fields;
use App\Collections\Reader;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Site;
use App\View\Tags;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CollectionLists
{
    /** A Map block shows either a GPX track, which is fixed in the page, or places from a collection. */
    public static function isBound(string $type, array $props): bool
    {
        return in_array($type, ['CollectionList', 'Progress'], true) || ($type === 'Track' && ($props['show'] ?? null) === 'places');
    }

    /** @return array<string, array<string, mixed>> The settings of each block that shows a collection, by block ID */
    public static function bindings(array $tree): array
    {
        $uses = [];
        foreach ($tree as $block) {
            if (! is_array($block)) {
                continue;
            }
            if (is_string($block['type'] ?? null) && self::isBound($block['type'], $block['props'] ?? [])) {
                $uses[$block['props']['id']] = ['type' => $block['type']] + $block['props'];
            } else {
                $uses += self::bindings($block);
            }
        }

        return $uses;
    }

    public static function check(array $tree, bool $publish = false): array
    {
        $bindings = self::bindings($tree);
        $ids = array_unique(array_column($bindings, 'collection'));
        $wanted = array_filter($ids);
        if (! $ids) {
            return [];
        }
        $available = CmsCollection::whereKey($wanted)->whereNotNull('live')->whereNull('archived_at')->when($publish, fn ($query) => $query->lockForUpdate())->get(['id', 'live'])->keyBy('id');
        if ($publish && array_diff($ids, $available->keys()->all())) {
            Fields::error('Choose a published collection for every list, map of places and progress block.');
        }
        if (array_diff($wanted, $available->keys()->all())) {
            throw new InvalidArgumentException('Choose a collection from this site.');
        }

        foreach ($publish ? $bindings : [] as $block) {
            $collection = $available[$block['collection']];
            if ($block['type'] === 'Track' && CollectionView::locationField($collection, $block['place'] ?? '') === null) {
                Fields::error("Add a map location field to {$collection->live['name']}, or choose another collection for the map.");
            }
            if ($block['type'] === 'Progress' && ! TripRecords::linksTo($collection)) {
                Fields::error("Progress counts items that trips choose. Add a field for {$collection->live['name']} to Trips, or choose another collection.");
            }
        }

        return $available->keys()->all();
    }

    public static function publish(Post $post, array $tree): void
    {
        $ids = self::check($tree, true);
        $uses = DB::table('cms_list_uses');
        $base = ['site_id' => Site::currentId(), 'post_id' => $post->id];
        $uses->where($base)->delete();
        if ($ids) {
            $uses->insert(array_map(fn ($id) => $base + ['collection_id' => $id], $ids));
        }
    }

    public static function choices(): array
    {
        return CmsCollection::whereNotNull('live')->whereNull('archived_at')->get(['id', 'live'])->map(fn ($c) => [
            'id' => (string) $c->id, 'title' => $c->live['name'], 'url' => route('admin.collections.items', $c, false),
            'counted' => TripRecords::linksTo($c),
            'fields' => array_values(array_map(fn (array $field) => ['id' => $field['id'], 'label' => $field['label'], 'type' => $field['type']],
                array_filter($c->live['fields'], fn (array $field) => $field['id'] !== 'title' && in_array($field['type'], ['choice', 'text', 'location'], true)))),
        ])->all();
    }

    public static function render(Post $source, string $html, ?array $blocks): string
    {
        if (! str_contains($html, 'data-collection-list=')) {
            return $html;
        }
        $bindings = self::bindings($blocks ?? $source->liveVersion()?->blocks ?? []);
        $collections = CmsCollection::whereNotNull('live')->whereNull('archived_at')->whereKey(array_filter(array_column($bindings, 'collection')))->get()->keyBy('id');
        $reader = app(Reader::class);
        $views = [];
        $doc = HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
        foreach ($doc->querySelectorAll('div[data-collection-list]') as $node) {
            $instance = $node->getAttribute('data-collection-list');
            $props = $bindings[$instance] ?? null;
            unset($bindings[$instance]);
            $collection = $collections->get($props['collection'] ?? null);
            if (! $collection) {
                $node->remove();

                continue;
            }
            $views[$collection->id] ??= new CollectionView($collection, $reader);
            $text = $views[$collection->id]->html($props, Tags::inPost($source, $props['heading'] ?? ''), Tags::inPost($source, $props['words'] ?? ''));
            if ($text === '') {
                $node->remove();

                continue;
            }
            $node->removeAttribute('data-collection-list');
            $node->innerHTML = $text;
        }

        return $doc->body->innerHTML;
    }
}
