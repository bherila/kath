<?php

namespace App\View;

use App\Collections\ItemSummary;
use App\Collections\MetaPattern;
use App\Collections\Reader;
use App\Collections\TripRecords;
use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\SiteSettings;

/**
 * Values an editor can put in text, such as {happened_on} or {site.name}.
 *
 * Saved text holds the IDs. Readers get the current values each time a page is shown.
 * Braces around anything else are ordinary text.
 */
final class Tags
{
    public const string PAGE = 'page.title';

    private const array SITE = ['site.name' => 'Site name', 'site.climbed' => '14ers climbed'];

    /** What a menu offers for site settings. */
    public static function site(): array
    {
        return self::choices('Site', self::SITE, self::siteValues(array_keys(self::SITE)));
    }

    /** A shared design appears on many pages, so the title has no single value there. */
    public static function design(): array
    {
        return [...self::choices('This page', [self::PAGE => 'Page title'], [self::PAGE => 'Changes with the page']), ...self::site()];
    }

    /** @param list<string> $without Fields that would contain themselves, such as a summary */
    public static function post(Post $post, array $without = []): array
    {
        if ($post->isPage()) {
            return [...self::choices('This page', [self::PAGE => 'Page title'], [self::PAGE => $post->title ?? '']), ...self::site()];
        }
        $fields = array_diff_key(self::fields(TripRecords::trips()), array_flip($without));

        return [...self::choices('This trip', $fields, $post->exists ? self::postValues($post, array_keys($fields)) : []), ...self::site()];
    }

    public static function collection(CmsCollection $collection, ?CmsItem $sample): array
    {
        $fields = self::fields($collection);

        return [...self::choices($collection->live['name'], $fields, $sample ? self::itemValues($collection, $sample, array_keys($fields)) : []), ...self::site()];
    }

    /** @return array<string, string> The published fields that make sense in text, by ID */
    private static function fields(CmsCollection $collection): array
    {
        return array_column(array_filter($collection->live['fields'], MetaPattern::isText(...)), 'label', 'id');
    }

    /** @return list<array> The published fields and the site's, for MetaPattern */
    public static function definitions(CmsCollection $collection): array
    {
        return [...$collection->live['fields'], ...array_map(
            fn (string $id, string $label) => ['id' => $id, 'label' => $label, 'type' => 'text'],
            array_keys(self::SITE), self::SITE,
        )];
    }

    /** @return list<array{id: string, label: string, group: string, value: string}> */
    private static function choices(string $group, array $labels, array $values): array
    {
        return array_map(fn (string $id, string $label) => ['id' => $id, 'label' => $label, 'group' => $group, 'value' => $values[$id] ?? ''],
            array_map(strval(...), array_keys($labels)), array_values($labels));
    }

    /** Text in settings and in shared designs. */
    public static function inSite(?string $text, string $page = ''): string
    {
        return self::fill($text ?? '', fn (array $ids) => self::siteValues($ids) + [self::PAGE => $page]);
    }

    public static function inPost(Post $post, ?string $text): string
    {
        return self::fill($text ?? '', fn (array $ids) => self::postValues($post, $ids));
    }

    /** Values are escaped, so this is safe in the text and the attributes of a post's HTML. */
    public static function inHtml(Post $post, ?string $html): string
    {
        return self::fill($html ?? '', fn (array $ids) => array_map(e(...), self::postValues($post, $ids)));
    }

    /** For editors reading a saved value. Names stand in for IDs. */
    public static function readable(string $text): string
    {
        if (! MetaPattern::ids($text)) {
            return $text;
        }

        return MetaPattern::decode($text, [...self::definitions(TripRecords::trips()), ['id' => self::PAGE, 'label' => 'Page title']]);
    }

    /**
     * Tags in a draft that a reader would see nothing for.
     *
     * @return list<string>
     */
    public static function empty(Post $post): array
    {
        $texts = [$post->summary ?? ''];
        $blocks = $post->draft ?? [];
        array_walk_recursive($blocks, function (mixed $value) use (&$texts): void {
            if (is_string($value)) {
                $texts[] = $value;
            }
        });
        $empty = array_keys(self::postValues($post, MetaPattern::ids(...$texts)), '', true);

        return array_map(function (string $id): string {
            $name = trim(self::readable('{'.$id.'}'), '{}');

            return $name === $id ? 'A removed field' : $name;
        }, $empty);
    }

    /** @param callable(list<string>): array<string, string> $values Asked only when the text has tags */
    private static function fill(string $text, callable $values): string
    {
        $ids = MetaPattern::ids($text);

        return $ids ? MetaPattern::replace($text, $values($ids)) : $text;
    }

    private static function siteValues(array $ids): array
    {
        $values = [];
        if (in_array('site.name', $ids, true)) {
            $values['site.name'] = SiteSettings::read()['name'];
        }
        if (in_array('site.climbed', $ids, true)) {
            $values['site.climbed'] = (string) count(TripRecords::climbed());
        }

        return $values;
    }

    /** @return array<string, string> */
    public static function postValues(Post $post, array $ids): array
    {
        if (! $ids) {
            return [];
        }
        if ($post->isPage()) {
            return self::siteValues($ids) + [self::PAGE => $post->title];
        }
        $item = (new CmsItem)->forceFill(['live' => ['values' => TripRecords::values($post)]]);
        $values = self::itemValues(TripRecords::trips(), $item, $ids);
        // Trips from before collections keep their peaks in the post.
        if ($post->collection_values === null && isset($values['peaks'])) {
            $values['peaks'] = implode(', ', array_column($post->peaks ?? [], 'name'));
        }

        return $values;
    }

    /** @return array<string, string> Every ID known here. Empty when the item has nothing for it. */
    public static function itemValues(CmsCollection $collection, CmsItem $item, array $ids): array
    {
        $fields = self::fields($collection);
        $used = array_values(array_intersect(array_map(strval(...), array_keys($fields)), $ids));
        // Generated IDs are never ordinary text, so one that is missing here was removed.
        $removed = preg_grep('/^f_[0-9a-z]{26}$/Di', $ids);
        $values = self::siteValues($ids) + array_fill_keys([...$used, ...$removed], '');
        if ($used) {
            $lines = array_map(fn (string $id) => ['field' => $id], $used);
            foreach (app(Reader::class)->rows($collection, collect([$item]), ['lines' => $lines], false)[0]['parts'] as $part) {
                $values[$part['field']] = ItemSummary::plain($part['content']);
            }
        }
        if (($values['categories'] ?? '') !== '' && $collection->system_key === 'trips') {
            $names = SiteSettings::categories();
            $values['categories'] = implode(', ', array_map(fn ($slug) => $names[$slug] ?? $slug, $item->live['values']['categories']));
        }

        return $values;
    }
}
