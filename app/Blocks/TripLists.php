<?php

namespace App\Blocks;

use App\Models\Post;
use App\Models\SiteSettings;
use App\View\Tags;
use Dom\HTMLDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** The editor supplies placeholders. The corresponding saved blocks control what readers see. */
final class TripLists
{
    public const TYPES = ['LatestPosts', 'FeaturedTrips', 'CategoryPosts', 'RelatedPosts'];

    // Fields and categories fill the tags in a summary.
    private const COLUMNS = ['id', 'slug', 'title', 'summary', 'happened_on', 'cover', 'categories', 'peaks', 'collection_values'];

    /** @return array<string, array{type:string, props:array}> */
    public static function lists(array $tree): array
    {
        $lists = [];
        foreach ($tree as $item) {
            if (! is_array($item)) {
                continue;
            }
            if (in_array($item['type'] ?? null, self::TYPES, true)) {
                $lists[$item['props']['id']] = $item;
            } else {
                $lists += self::lists($item);
            }
        }

        return $lists;
    }

    private static function document(string $html): HTMLDocument
    {
        return HTMLDocument::createFromString('<!doctype html><html><body>'.$html.'</body></html>', LIBXML_NOERROR, 'UTF-8');
    }

    /** @return Builder<Post> */
    private static function trips(?Post $source): Builder
    {
        $query = Post::query()->published()->whereNull('page_path');

        return $source ? $query->whereKeyNot($source->id) : $query;
    }

    /** An inexpensive snapshot for the editing canvas. The preview page queries live data. */
    public static function editor(?Post $source): array
    {
        return [
            'categories' => SiteSettings::categories(),
            'related' => $source->categories ?? [],
            'trips' => self::trips($source)->newestFirst()->get(self::COLUMNS)
                ->map(fn (Post $trip) => [
                    'id' => (string) $trip->id,
                    'title' => $trip->title,
                    'categories' => $trip->categories ?? [],
                    'cover' => $trip->cover,
                    'summary' => $trip->summaryText(),
                    'date' => $trip->happened_on->format('M j, Y'),
                ])->all(),
        ];
    }

    /** @return list<int> */
    private static function featured(array $lists): array
    {
        $ids = [];
        foreach ($lists as $list) {
            if ($list['type'] === 'FeaturedTrips') {
                foreach ($list['props']['trips'] as $id) {
                    $ids[(int) $id] = true;
                }
            }
        }

        return array_keys($ids);
    }

    /** @return array<int, string> */
    public static function broken(Post $source): array
    {
        $ids = self::featured(self::lists($source->draft ?? []));
        if ($ids === []) {
            return [];
        }
        $available = self::trips($source)->whereKey($ids)->pluck('id')->all();

        return array_fill_keys(array_diff($ids, $available), 'Unavailable featured trip');
    }

    /** The caller holds the source row lock and updates its published links in the same transaction.
     * @return array<int, true>
     */
    public static function publishedTargets(Post $source, array $blocks, ?string $html): array
    {
        $lists = self::lists($blocks);
        $markers = [];
        if (str_contains($html ?? '', 'data-trip-list=')) {
            foreach (self::document($html)->querySelectorAll('div[data-trip-list]') as $marker) {
                $markers[] = $marker->getAttribute('data-trip-list');
            }
        }
        if (count($markers) !== count($lists) || array_diff(array_keys($lists), $markers)) {
            throw ValidationException::withMessages(['links' => 'The post lists differ from the saved blocks. Reopen the editor and save again.']);
        }

        foreach ($lists as $list) {
            if ($list['type'] === 'CategoryPosts' && ! array_key_exists($list['props']['category'], SiteSettings::categories())) {
                throw ValidationException::withMessages(['links' => 'Choose a category for each category list before publishing.']);
            }
            if ($list['type'] === 'FeaturedTrips' && $list['props']['trips'] === []) {
                throw ValidationException::withMessages(['links' => 'Choose at least one featured trip before publishing.']);
            }
        }

        $ids = self::featured($lists);
        if ($ids !== []) {
            $available = self::trips($source)->whereKey($ids)->orderBy('id')->lockForUpdate()->pluck('id')->all();
            $missing = array_diff($ids, $available);
            if ($missing) {
                throw ValidationException::withMessages(['links' => 'Choose other published trips or remove these selections before publishing. Trip IDs '.implode(', ', $missing)]);
            }
        }

        return array_fill_keys($ids, true);
    }

    /** Draft and history views supply their own blocks. A live view uses only the published snapshot. */
    public static function render(Post $source, string $html, ?array $blocks): string
    {
        if (! str_contains($html, 'data-trip-list=')) {
            return $html;
        }
        $blocks ??= $source->versions()->where('published', true)->first(['blocks'])?->blocks ?? [];
        $lists = self::lists($blocks);
        $ids = self::featured($lists);
        $featured = $ids === [] ? collect() : self::trips($source)->whereKey($ids)->get(self::COLUMNS)->keyBy('id');
        $cache = [];
        $doc = self::document($html);
        foreach ($doc->querySelectorAll('div[data-trip-list]') as $marker) {
            $list = $lists[$marker->getAttribute('data-trip-list')] ?? null;
            if (! $list) {
                $marker->remove();

                continue;
            }
            $props = $list['props'];
            if ($list['type'] === 'FeaturedTrips') {
                $posts = collect($props['trips'])->map(fn ($id) => $featured->get($id))->filter();
            } else {
                $filter = $list['type'].':'.($props['category'] ?? '');
                $cache[$filter] ??= self::automatic($source, $list);
                $posts = $cache[$filter]->take((int) $props['limit']);
            }
            if ($posts->isEmpty()) {
                $marker->remove();

                continue;
            }
            $marker->removeAttribute('data-trip-list');
            $marker->setAttribute('class', 'block-trips');
            $marker->innerHTML = view('partials.trip-list', ['heading' => Tags::inPost($source, $props['heading']), 'posts' => $posts])->render();
        }

        return $doc->body->innerHTML;
    }

    /** Share one bounded result per filter across every slot and display limit. */
    private static function automatic(Post $source, array $list): Collection
    {
        $query = self::trips($source)->newestFirst();
        if ($list['type'] === 'CategoryPosts') {
            $category = $list['props']['category'];
            if (! array_key_exists($category, SiteSettings::categories())) {
                return collect();
            }
            $query->inCategory($category);
        } elseif ($list['type'] === 'RelatedPosts') {
            if (! $source->categories) {
                return collect();
            }
            $query->where(function (Builder $match) use ($source): void {
                foreach ($source->categories as $category) {
                    $match->orWhereJsonContains('categories', $category);
                }
            });
        }

        return $query->limit(12)->get(self::COLUMNS);
    }
}
