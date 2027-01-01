<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Trip stories retain their editor, address and history. The directory uses ordinary item IDs. */
final class TripRecords
{
    public static function install(int $site): void
    {
        $create = static function (string $key, string $name, array $fields) use ($site): int {
            $schema = json_encode(['name' => $name, 'fields' => [Fields::title(), ...$fields]], JSON_THROW_ON_ERROR);

            return DB::table('cms_collections')->insertGetId(['site_id' => $site, 'system_key' => $key, 'draft' => $schema, 'live' => $schema, 'revision' => 1, 'published_revision' => 1, 'created_at' => now(), 'updated_at' => now()]);
        };
        $peaks = $create('peaks', 'Peaks', [
            ['id' => 'elevation', 'label' => 'Elevation', 'type' => 'number', 'unit' => 'ft', 'required' => true],
        ]);
        $create('trips', 'Trips', [
            ['id' => 'summary', 'label' => 'Summary', 'type' => 'long_text', 'required' => true],
            ['id' => 'happened_on', 'label' => 'Trip date', 'type' => 'date', 'required' => true],
            ['id' => 'categories', 'label' => 'Categories', 'type' => 'multi_choice', 'required' => true],
            ['id' => 'cover', 'label' => 'Cover image', 'type' => 'image', 'required' => false],
            ['id' => 'peaks', 'label' => 'Peaks', 'type' => 'reference', 'required' => false, 'multiple' => true, 'collection_id' => $peaks],
        ]);
    }

    public static function trips(): CmsCollection
    {
        return CmsCollection::where('system_key', 'trips')->sole();
    }

    public static function fields(CmsCollection $schema): array
    {
        return array_values(array_filter($schema->live['fields'], fn ($field) => ! in_array($field['id'], ['title', 'happened_on', 'categories', 'summary', 'cover'], true)));
    }

    public static function submitted(array $data): array
    {
        Site::query()->lockForUpdate()->findOrFail(Site::currentId());
        $schema = CmsCollection::where('system_key', 'trips')->lockForUpdate()->sole();
        if ((int) $data['schema_revision'] !== $schema->published_revision) {
            throw ValidationException::withMessages(['extra' => 'Trip fields changed. Review the new fields before saving.']);
        }
        $fields = self::fields($schema);

        return FieldValues::normalize($fields, FieldValues::fromForm($fields, $data['extra'] ?? []), false);
    }

    public static function sync(Post $post, User $user, bool $publish = false): void
    {
        $draft = $post->draftCopy();
        if ($post->isPage() || $draft->collection_values === null) {
            return;
        }
        $schema = self::trips();
        $values = self::values($draft);
        $item = CmsItem::where('post_id', $post->id)->first();
        $catalog = app(Catalog::class);
        $item = $catalog->saveItem($schema, $item, ['slug' => $post->slug, 'values' => $values], $item?->revision ?? 0, $user, $post->id);
        if ($publish) {
            $catalog->publish($item, $item->revision, $user);
        }
    }

    /** The trip as its item in the Trips collection. */
    public static function values(Post $post): array
    {
        return ['title' => $post->title, 'summary' => $post->summary, 'categories' => $post->categories,
            'happened_on' => $post->happened_on?->toDateString(), 'cover' => $post->cover] + ($post->collection_values ?? []);
    }

    public static function retire(Post $post, bool $delete): void
    {
        if (Catalog::referencesPost($post->id)) {
            Fields::error('Remove the published collection links before taking this content offline.');
        }
        $item = CmsItem::where('post_id', $post->id)->first();
        if (! $item) {
            return;
        }
        $catalog = app(Catalog::class);
        if ($delete) {
            $catalog->archive($item, $item->revision, auth()->user());
        } else {
            $catalog->withdraw($item, $item->revision, auth()->user());
        }
    }

    public static function describe(array $values): string
    {
        $fields = self::fields(self::trips());
        $choices = Choices::forFields($fields);
        $out = [];
        foreach ($fields as $field) {
            if (! isset($values[$field['id']])) {
                continue;
            }
            $value = $values[$field['id']];
            $labels = $choices[$field['collection_id'] ?? 'posts'] ?? [];
            $text = match ($field['type']) {
                'post','reference' => implode(', ', array_map(fn ($id) => ($labels[$id] ?? 'Unavailable').' (#'.$id.')', (array) $value)),
                'boolean' => $value ? 'Yes' : 'No',
                'choice', 'multi_choice' => ChoiceLabels::display($field, $value),
                'track' => ($choices['uploads']->get('track')?->firstWhere('key', $value['key'])->name ?? 'Unavailable track')
                    .($value['ends'] === 'shown' ? ' · Whole track' : ' · Start and end hidden'),
                default => is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : (string) $value,
            };
            $out[] = $field['label'].' · '.$text;
        }

        return implode("\n", $out);
    }

    public static function peaks(Post $post, bool $preview): array
    {
        if ($post->collection_values === null) {
            return $post->peaks ?? [];
        }
        $ids = $post->collection_values['peaks'] ?? [];
        if (! $ids) {
            return [];
        }
        $items = CmsItem::whereKey($ids)->whereNull('archived_at')->get()->keyBy('id');
        $result = [];
        foreach ($ids as $id) {
            $item = $items->get($id);
            $data = $item?->live ?? ($preview ? $item?->draft : null);
            if ($data && isset($data['values']['elevation'])) {
                $result[] = ['name' => $data['values']['title'], 'elevation' => $data['values']['elevation']];
            }
        }

        return $result;
    }

    /** Whether trips have a field for choosing items of this collection. */
    public static function linksTo(CmsCollection $collection): bool
    {
        return self::linkFields($collection->id) !== [];
    }

    /** @return list<string> */
    private static function linkFields(int $collection): array
    {
        return array_column(array_filter(self::trips()->live['fields'], fn (array $field) => ($field['collection_id'] ?? null) === $collection), 'id');
    }

    /**
     * Published trips by the item they chose, newest first. Nobody marks an item as done by hand.
     *
     * @return array<int, list<Post>>
     */
    public static function byItem(CmsCollection $collection): array
    {
        $links = DB::table('cms_references as r')->join('cms_items as t', 't.id', '=', 'r.source_id')
            ->join('cms_items as i', 'i.id', '=', 'r.item_id')
            ->where('r.site_id', Site::currentId())->where('i.collection_id', $collection->id)
            ->where('t.collection_id', self::trips()->id)->whereIn('r.field_id', self::linkFields($collection->id))
            ->whereNotNull('t.live')->whereNotNull('t.post_id')
            ->distinct()->get(['t.post_id', 'i.id'])->groupBy('post_id');
        $names = $collection->system_key === 'peaks' ? self::namesOfOlderPeaks($collection) : [];
        $trips = [];
        foreach (Post::published()->whereNull('page_path')->newestFirst()->get(['id', 'slug', 'title', 'page_path', 'happened_on', 'peaks', 'collection_values']) as $post) {
            // Trips from before collections keep only the names of their peaks.
            $ids = $post->collection_values === null
                ? array_map(fn (array $peak) => $names[Str::lower($peak['name'])] ?? null, $post->peaks ?? [])
                : $links->get($post->id, collect())->pluck('id')->all();
            foreach (array_unique(array_filter($ids)) as $id) {
                $trips[$id][] = $post;
            }
        }

        return $trips;
    }

    /** @return array<string, int> Without names that several peaks share */
    private static function namesOfOlderPeaks(CmsCollection $peaks): array
    {
        if (! Post::published()->whereNull('page_path')->whereNull('collection_values')->exists()) {
            return [];
        }

        return $peaks->items()->whereNotNull('live')->get(['id', 'live'])
            ->groupBy(fn (CmsItem $item) => Str::lower($item->live['values']['title']))
            ->filter(fn ($items) => $items->count() === 1)->map(fn ($items) => $items[0]->id)->all();
    }

    /** Hydrate the reverse links and all peaks with bounded queries, keeping equal names distinct. */
    public static function climbed(): array
    {
        $records = DB::table('cms_references as r')->join('cms_items as t', 't.id', '=', 'r.source_id')
            ->join('cms_items as p', 'p.id', '=', 'r.item_id')
            ->where('r.site_id', Site::currentId())->where('r.field_id', 'peaks')->whereNotNull('t.post_id')
            ->whereNotNull('p.live')->whereNotNull('t.live')->get(['t.post_id', 'p.id', 'p.live'])->groupBy('post_id');
        $peaks = [];
        foreach (Post::published()->inCategory('14ers')->whereKey($records->keys()->all())->newestFirst()->get(['id', 'slug', 'happened_on']) as $post) {
            foreach ($records[$post->id] as $peak) {
                $values = json_decode($peak->live, true, flags: JSON_THROW_ON_ERROR)['values'];
                if ($values['elevation'] < 14000) {
                    continue;
                }
                $peaks[$peak->id] ??= ['name' => $values['title'], 'elevation' => $values['elevation'], 'posts' => []];
                $peaks[$peak->id]['posts'][] = $post;
            }
        }

        return array_values($peaks);
    }
}
