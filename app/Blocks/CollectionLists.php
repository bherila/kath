<?php

namespace App\Blocks;

use App\Collections\Fields;
use App\Collections\Presentation;
use App\Collections\Reader;
use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Site;
use App\View\Tags;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

final class CollectionLists
{
    public static function bindings(array $tree): array
    {
        $uses = [];
        foreach ($tree as $block) {
            if (! is_array($block)) {
                continue;
            }
            if (($block['type'] ?? null) === 'CollectionList') {
                $uses[$block['props']['id']] = $block['props'];
            } else {
                $uses += self::bindings($block);
            }
        }

        return $uses;
    }

    public static function check(array $tree, bool $publish = false): array
    {
        $ids = array_unique(array_column(self::bindings($tree), 'collection'));
        $wanted = array_filter($ids);
        if (! $ids) {
            return [];
        }
        $available = CmsCollection::whereKey($wanted)->whereNotNull('live')->whereNull('archived_at')->when($publish, fn ($query) => $query->lockForUpdate())->pluck('id')->all();
        if ($publish && array_diff($ids, $available)) {
            Fields::error('Choose a published collection for every collection list.');
        }
        if (array_diff($wanted, $available)) {
            throw new InvalidArgumentException('Choose a collection from this site.');
        }

        return $available;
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
        $rendered = [];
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
            $id = $collection->id;
            $design = Presentation::current($id);
            $rows = $rendered[$id] ??= $reader->rows($collection, $reader->items($collection, $design), $design, true);
            if (! $rows) {
                $node->remove();

                continue;
            }
            $node->removeAttribute('data-collection-list');
            $node->innerHTML = view('collections.cards', ['rows' => $rows, 'heading' => Tags::inPost($source, $props['heading'] ?? '')])->render();
        }

        return $doc->body->innerHTML;
    }
}
