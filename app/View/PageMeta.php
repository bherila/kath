<?php

namespace App\View;

use App\Collections\ItemSummary;
use App\Collections\MetaPattern;
use App\Collections\Presentation;
use App\Collections\Reader;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\SiteSettings;
use App\Rules\MetaTags;
use Illuminate\Support\Str;

/**
 * The title and meta tags of a public page.
 *
 * A page's own choices come first, then its collection's pattern, then what the page shows.
 */
final class PageMeta
{
    /**
     * @param  ?array  $design  A Trips design to preview instead of the published one
     * @return array{title: string, description: string, image: ?array, site_name: bool, hidden: bool, tags: list<array{name: string, content: string}>}
     */
    public static function post(Post $post, ?array $design = null): array
    {
        $own = $post->seo ?? [];
        if ($ids = MetaPattern::ids(...MetaPattern::texts($own))) {
            // Braces around anything else are the writer's own.
            $values = Tags::postValues($post, $ids) + array_combine($ids, array_map(fn (string $id) => '{'.$id.'}', $ids));
            $own['tags'] = self::fillTags($own['tags'] ?? [], $values);
            foreach (['title', 'description'] as $key) {
                $own[$key] = MetaPattern::fill($own[$key] ?? '', $values);
            }
        }
        $shared = self::trip($post, design: $design);

        return [
            'title' => ($own['title'] ?? '') ?: $shared['title'] ?? $post->title,
            'description' => ($own['description'] ?? '') ?: $shared['description'] ?? $post->summaryText(),
            'image' => $post->cover ?? $shared['image'] ?? null,
            'site_name' => $own['site_name'] ?? $shared['site_name'] ?? true,
            'hidden' => $own['hidden'] ?? false,
            'tags' => [...$shared['tags'] ?? [], ...$own['tags'] ?? []],
        ];
    }

    /** @param array $row The item as its page shows it, from Reader */
    public static function item(CmsCollection $collection, CmsItem $item, array $row, array $design): array
    {
        $own = self::filled($collection, $item, $design['meta'] ?? []);

        return [
            'title' => $own['title'] ?? $row['title'],
            'description' => $own['description'] ?? ItemSummary::text($row),
            'image' => $own['image'] ?? ItemSummary::image($row),
            'site_name' => $own['site_name'] ?? true,
            'hidden' => $own['hidden'] ?? false,
            'tags' => $own['tags'] ?? [],
        ];
    }

    /** What the Trips collection gives this trip. Empty for a page or an older trip without fields. */
    public static function trip(Post $post, bool $draft = false, ?array $design = null): array
    {
        if ($post->isPage() || $post->collection_values === null) {
            return [];
        }
        $trips = TripRecords::trips();
        $meta = ($design ?? Presentation::current($trips->id))['meta'] ?? [];
        $item = $meta ? CmsItem::where('post_id', $post->id)->first() : null;
        if ($item && $draft) {
            $item->live = $item->draft;
        }

        return $item?->live ? self::filled($trips, $item, $meta) : [];
    }

    /** The settings with this item's values in place of the fields. Empty results are left out. */
    private static function filled(CmsCollection $collection, CmsItem $item, array $meta): array
    {
        if (! $meta) {
            return [];
        }
        $values = Tags::itemValues($collection, $item, MetaPattern::ids(...MetaPattern::texts($meta)));
        $image = null;
        if (isset($meta['image'])) {
            $row = app(Reader::class)->rows($collection, collect([$item]), ['lines' => [['field' => $meta['image']]]], false)[0];
            $image = $row['parts'][0]['content'][0]['image'] ?? null;
        }
        $tags = self::fillTags($meta['tags'] ?? [], $values);

        return array_filter([
            'title' => Str::limit(MetaPattern::fill($meta['title'] ?? '', $values), 200, '…', preserveWords: true),
            'description' => Str::limit(MetaPattern::fill($meta['description'] ?? '', $values), 300, '…', preserveWords: true),
            'image' => $image,
            'site_name' => $meta['site_name'] ?? null,
            'hidden' => $meta['hidden'] ?? null,
            'tags' => $tags,
        ], fn (mixed $value) => $value !== null && $value !== '' && $value !== []);
    }

    /** Tags with their fields filled, without those left empty. */
    private static function fillTags(array $tags, array $values): array
    {
        $filled = array_map(fn (array $tag) => ['content' => MetaPattern::fill($tag['content'], $values)] + $tag, $tags);

        return array_values(array_filter($filled, fn (array $tag) => $tag['content'] !== ''));
    }

    /** The browser tab and search title, in the site's own format. */
    public static function fullTitle(string $title, bool $siteName = true): string
    {
        $site = SiteSettings::read();
        if ($title === '') {
            return $site['name'];
        }

        return $siteName ? strtr($site['title_format'], ['{page}' => $title, '{site}' => $site['name']]) : $title;
    }

    /** Later tags replace earlier ones with the same name: site, then collection, then page. */
    public static function tags(array $own): array
    {
        $tags = [];
        foreach ([...SiteSettings::read()['tags'], ...$own] as $tag) {
            $tags[strtolower($tag['name'])] = $tag;
        }

        return array_values($tags);
    }

    /** Validation for the fields that every search and sharing form has. */
    public static function rules(string $name, int $title, int $description): array
    {
        return [
            $name.'.title' => ['nullable', 'string', 'max:'.$title],
            $name.'.description' => ['nullable', 'string', 'max:'.$description],
            $name.'.site_name' => ['sometimes', 'boolean'],
            $name.'.hidden' => ['sometimes', 'boolean'],
            $name.'.tags' => ['nullable', 'string', 'max:20000', new MetaTags],
        ];
    }

    /** Keep only what differs from automatic, so an untouched form saves nothing. */
    public static function fromInput(?array $input, bool $siteName = true): ?array
    {
        $input ??= [];
        $chosen = filter_var($input['site_name'] ?? $siteName, FILTER_VALIDATE_BOOLEAN);

        return array_filter([
            'title' => $input['title'] ?? null,
            'description' => $input['description'] ?? null,
            'image' => $input['image'] ?? null,
            'site_name' => $chosen === $siteName ? null : $chosen,
            'hidden' => filter_var($input['hidden'] ?? false, FILTER_VALIDATE_BOOLEAN) ?: null,
            'tags' => MetaTags::parse($input['tags'] ?? null) ?: null,
        ], fn (mixed $value) => $value !== null) ?: null;
    }

    public static function describe(?array $seo): string
    {
        return Tags::readable(implode("\n", array_filter([
            isset($seo['title']) ? 'Title · '.$seo['title'] : '',
            isset($seo['description']) ? 'Description · '.$seo['description'] : '',
            isset($seo['site_name']) ? ($seo['site_name'] ? 'With the site name' : 'Without the site name') : '',
            isset($seo['hidden']) ? 'Hidden from search engines' : '',
            MetaTags::text($seo['tags'] ?? []),
        ])));
    }
}
