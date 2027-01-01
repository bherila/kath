<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use App\Models\User;
use App\Rules\PagePath;
use App\Uploads\PublishedMedia;
use App\View\PageMeta;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** A layout is versioned independently of the records rendered through it. */
final class Presentation
{
    public static function designs(int $collection): Builder
    {
        return DB::table('cms_designs')->where('site_id', Site::currentId())->where('collection_id', $collection)->orderByDesc('revision');
    }

    public static function addresses(): Builder
    {
        return DB::table('cms_addresses')->where('site_id', Site::currentId());
    }

    public static function current(int $collection, bool $preview = false): array
    {
        $json = self::designs($collection)->when(! $preview, fn ($q) => $q->where('published', true))->value('design');

        return $json ? json_decode($json, true, flags: JSON_THROW_ON_ERROR) : ['prefix' => null, 'lines' => [], 'sort' => 'title', 'direction' => 'asc', 'limit' => 12];
    }

    /** The page to return to from an item. Trips and the homepage are not lists of their own. */
    public static function listPage(int $collection): ?Post
    {
        $uses = DB::table('cms_list_uses')->where('site_id', Site::currentId())->where('collection_id', $collection)->select('post_id');

        return Post::published()->whereIn('id', $uses)->whereNotNull('page_path')->where('page_path', '!=', '/')->orderBy('id')->first(['id', 'title', 'slug', 'page_path']);
    }

    /** Item addresses for search engines, without collections that ask to be left out. */
    public static function listed(): Builder
    {
        $hidden = CmsCollection::whereNotNull('live')->pluck('id')->filter(fn ($id) => self::current($id)['meta']['hidden'] ?? false);

        return self::addresses()->where('current', true)
            ->whereNotIn('item_id', DB::table('cms_items')->whereIn('collection_id', $hidden)->select('id'));
    }

    private function validate(CmsCollection $collection, array $input): array
    {
        if (! $collection->live || $collection->archived_at) {
            Fields::error('Publish the collection first.');
        }
        $fields = array_column($collection->live['fields'], null, 'id');
        $scalar = array_keys(array_filter($fields, fn ($f) => in_array($f['type'], Fields::SCALARS, true)));
        $data = validator($input, [
            'prefix' => ['nullable', 'string', 'max:38', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D'],
            'lines' => ['present', 'array', 'list', 'max:60'],
            'lines.*' => ['array:field,before,after,card'],
            'lines.*.field' => ['required', Rule::in(array_keys($fields))],
            'lines.*.before' => ['nullable', 'string', 'max:100'], 'lines.*.after' => ['nullable', 'string', 'max:100'],
            'lines.*.card' => ['sometimes', 'boolean'],
            'sort' => ['required', 'string', Rule::in($scalar)], 'direction' => ['required', 'in:asc,desc'],
            'limit' => ['required', 'integer', 'min:1', 'max:100'],
            'filter' => ['nullable', 'string', Rule::in($scalar)], 'operator' => ['nullable', 'in:=,>=,<='],
            'match' => ['nullable', 'string', 'max:500'],
            'meta' => ['sometimes', 'array:title,description,image,site_name,hidden,tags'],
            ...array_diff_key(PageMeta::rules('meta', 300, 1000), ['meta.tags' => true]),
            'meta.image' => ['nullable', Rule::in(array_keys(array_filter($fields, fn ($f) => in_array($f['type'], ['image', 'gallery'], true))))],
            'meta.tags' => ['sometimes', 'array', 'list', 'max:20'],
            'meta.tags.*' => ['array:name,content'],
            'meta.tags.*.name' => ['required', 'string', 'max:100'], 'meta.tags.*.content' => ['required', 'string', 'max:1000'],
        ])->validate();
        if (array_diff(MetaPattern::uses($data['meta'] ?? []), array_keys($fields))) {
            Fields::error('Search and sharing uses a field that is no longer published. Choose another.');
        }
        if ($filter = $data['filter'] ?? null) {
            $type = $fields[$filter]['type'];
            if ($type === 'choice' && ! in_array($data['match'] ?? null, $fields[$filter]['options'], true)) {
                Fields::error('Enter the stored value of a choice for this filter.');
            }
            if (! isset($data['match'],$data['operator']) || ($type === 'number' && ! is_numeric($data['match'])) || ($type === 'boolean' && ! in_array($data['match'], ['0', '1'], true))) {
                Fields::error('Supply a compatible filter value.');
            }
        }
        $prefix = $data['prefix'] ?? null;
        if ($prefix && ($collection->system_key === 'trips' || in_array($prefix, [...PagePath::reserved(), ...array_keys(SiteSettings::categories())], true))) {
            Fields::error('Choose an available path. Trips already have story pages.');
        }

        return $data;
    }

    public function save(CmsCollection $collection, array $design, int $revision, User $user): void
    {
        $this->write($collection, $revision, $user, $design);
    }

    public function publish(CmsCollection $collection, int $revision, User $user): void
    {
        $this->write($collection, $revision, $user, null);
    }

    private function write(CmsCollection $collection, int $revision, User $user, ?array $draft): void
    {
        Gate::forUser($user)->authorize('edit-site');
        DB::transaction(function () use ($collection, $revision, $user, $draft): void {
            $site = Site::currentId();
            Site::lockForUpdate()->findOrFail($site);
            $owner = CmsCollection::lockForUpdate()->findOrFail($collection->id);
            $latest = self::designs($owner->id)->lockForUpdate()->first();
            if ((int) ($latest->revision ?? 0) !== $revision || (! $latest && ! $draft)) {
                throw ValidationException::withMessages(['revision' => 'Layout changed. Reload to review the latest version.']);
            }
            $design = $this->validate($owner, $draft ?? json_decode($latest->design, true, flags: JSON_THROW_ON_ERROR));
            DB::table('cms_designs')->insert(['site_id' => $site, 'collection_id' => $owner->id, 'user_id' => $user->id, 'revision' => $revision + 1, 'published' => $draft === null, 'design' => json_encode($design, JSON_THROW_ON_ERROR), 'created_at' => now()]);
            if ($draft === null) {
                $owner->items()->whereNotNull('live')->chunkById(100, function ($items) use ($design): void {
                    self::claim($items, $design['prefix'] ?? null);
                });
            }
        }, 3);
    }

    /** Keep old addresses attached to the same immutable item, without redirect chains. */
    private static function claim($items, ?string $prefix): void
    {
        $site = Site::currentId();
        self::addresses()->whereIn('item_id', $items->modelKeys())->update(['current' => false]);
        if (! $prefix) {
            return;
        }
        $claims = [];
        foreach ($items as $item) {
            if (! $item->live) {
                continue;
            }
            $path = '/'.$prefix.'/'.$item->live['slug'];
            if (isset($claims[$path])) {
                Fields::error("Two items need $path. Change one address first.");
            }
            $claims[$path] = ['site_id' => $site, 'item_id' => $item->id, 'path' => $path, 'current' => true];
        }
        $paths = array_keys($claims);
        if (DB::table('page_addresses')->where('site_id', $site)->whereIn('path', $paths)->exists()) {
            Fields::error('A page or redirect already uses this item address.');
        }
        foreach (self::addresses()->whereIn('path', $paths)->lockForUpdate()->get() as $known) {
            if ($known->item_id !== $claims[$known->path]['item_id']) {
                Fields::error("Another item owns $known->path. Choose another address.");
            }
        }
        if ($claims) {
            DB::table('cms_addresses')->upsert(array_values($claims), ['site_id', 'path'], ['current']);
        }
    }

    public function changed(CatalogChanging $event): void
    {
        $record = $event->record;
        if ($record instanceof CmsCollection) {
            if (! $record->live && DB::table('cms_list_uses')->where('site_id', Site::currentId())->where('collection_id', $record->id)->exists()) {
                Fields::error('Remove this collection from published lists first.');
            }
            if ($record->live) {
                $fields = array_column($record->draft['fields'], null, 'id');
                foreach ([false, true] as $preview) {
                    $design = self::current($record->id, $preview);
                    $ids = array_filter([...array_column($design['lines'], 'field'), $design['sort'], $design['filter'] ?? null, ...MetaPattern::uses($design['meta'] ?? [])]);
                    if (array_diff($ids, array_keys($fields))) {
                        Fields::error('Disconnect the field from the saved and published item page, list or search and sharing before removing it.');
                    }
                    $filter = $fields[$design['filter'] ?? ''] ?? null;
                    if (($filter['type'] ?? null) === 'choice' && ! in_array($design['match'], $filter['options'], true)) {
                        Fields::error('Remove this choice from the saved and published list filters before deleting it.');
                    }
                }
            }

            return;
        }
        if (! in_array($event->action, ['publish', 'withdraw', 'archive'], true)) {
            return;
        }
        $keys = [];
        $values = $record->live['values'] ?? [];
        // A track's own key opens nothing. Publish only the version readers get.
        $tracks = array_filter(array_column($values ? $record->collection->live['fields'] : [], 'type', 'id'), fn (string $type) => $type === 'track');
        $uploads = Upload::whereIn('key', array_column(array_intersect_key($values, $tracks), 'key'))->get()->keyBy('key');
        foreach (array_intersect_key($values, $tracks) as $id => $track) {
            $keys[] = $uploads->get($track['key'])?->shownTrack($track['ends'])['key'] ?? null;
            unset($values[$id]);
        }
        array_walk_recursive($values, static function ($value, $key) use (&$keys) {
            if ($key === 'key') {
                $keys[] = $value;
            }
        });
        PublishedMedia::replace('item-'.$record->id, $keys);
        if (! $record->post_id) {
            self::claim($record->newCollection([$record]), self::current($record->collection_id)['prefix'] ?? null);
        }
    }
}
