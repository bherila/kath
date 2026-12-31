<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\CmsRecord;
use App\Models\Post;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class Catalog
{
    public function saveCollection(?CmsCollection $collection, array $draft, int $revision, User $user): CmsCollection
    {
        return DB::transaction(function () use ($collection, $draft, $revision, $user): CmsCollection {
            $record = $this->lock($collection ?? new CmsCollection, $revision, $user);
            $definition = Fields::definition($record, $draft);
            if ($record->exists) {
                Fields::compatible($record, $definition['fields'], false);
            }
            $record->draft = $definition;
            $this->commit($record, 'save', $user);

            return $record;
        }, 3);
    }

    public function saveItem(CmsCollection $collection, ?CmsItem $item, array $draft, int $revision, User $user, ?int $postId = null): CmsItem
    {
        return DB::transaction(function () use ($collection, $item, $draft, $revision, $user, $postId): CmsItem {
            $record = $this->lock($item ?? new CmsItem, $revision, $user);
            $owner = CmsCollection::whereNull('archived_at')->findOrFail($collection->id);
            if ($record->exists && $owner->id !== $record->collection_id) {
                Fields::error('That item belongs to another collection.');
            }
            if ($owner->published_revision !== $collection->published_revision) {
                $this->stale();
            }
            if (($owner->system_key === 'trips') !== ($postId !== null) || ($record->exists && $record->post_id !== $postId)) {
                Fields::error('Use the trip details form to edit trips.');
            }
            $record->collection_id = $owner->id;
            $record->post_id = $postId;
            $record->draft = $this->itemDraft($owner, $draft, false);
            $this->commit($record, 'save', $user);

            return $record;
        }, 3);
    }

    /** @param  list<int>  $together  Items being published at the same time, which this one may link to */
    public function itemDraft(CmsCollection $collection, array $draft, bool $publishing, array $together = []): array
    {
        if (! $collection->live || $collection->archived_at) {
            Fields::error('Publish the collection fields first.');
        }
        if (! is_array($draft['values'] ?? null)) {
            Fields::error('Item values are missing.');
        }
        $values = FieldValues::normalize($collection->live['fields'], $draft['values'], $publishing, $together);
        $slug = $draft['slug'] ?? Str::limit(Str::slug($values['title']), 120, '');
        if (! is_string($slug) || ! preg_match('/^(?=.{1,150}$)[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug)) {
            throw ValidationException::withMessages(['slug' => 'Use lowercase letters, numbers and single hyphens for the address.']);
        }

        return compact('slug', 'values');
    }

    /** @param  list<int>  $together  Items being published at the same time, which this one may link to */
    public function publish(CmsCollection|CmsItem $record, int $revision, User $user, array $together = []): void
    {
        DB::transaction(function () use ($record, $revision, $user, $together): void {
            $current = $this->lock($record, $revision, $user);
            if ($current instanceof CmsCollection) {
                $current->draft = Fields::definition($current, $current->draft);
                Fields::compatible($current, $current->draft['fields'], true);
            } else {
                $current->draft = $this->itemDraft($current->collection, $current->draft, true, $together);
            }
            $current->live = $current->draft;
            $current->published_revision = $revision + 1;
            $this->commit($current, 'publish', $user);
        }, 3);
        $record->refresh();
    }

    /**
     * Publish the drafts an editor picked, all together or not at all.
     *
     * @param  array<int, int>  $revisions  The revision the editor saw, by item ID
     */
    public function publishItems(CmsCollection $collection, array $revisions, User $user): void
    {
        DB::transaction(function () use ($collection, $revisions, $user): void {
            // Lock before the first read, or the batch could be checked against fields that just changed.
            Site::query()->lockForUpdate()->findOrFail(Site::currentId());
            $waiting = $collection->items()->whereKey(array_keys($revisions))->orderBy('id')->get();
            if ($waiting->count() !== count($revisions)) {
                throw ValidationException::withMessages(['items' => 'An item is no longer in this collection. Reload and choose again.']);
            }
            $problems = [];
            foreach ($waiting as $item) {
                try {
                    $this->publish($item, $revisions[$item->id], $user, array_keys($revisions));
                } catch (ValidationException $invalid) {
                    $problems[] = $item->draft['values']['title'].' · '.collect($invalid->errors())->flatten()->first();
                }
            }
            if ($problems) {
                throw ValidationException::withMessages(['items' => array_slice($problems, 0, 20)]);
            }
        }, 3);
    }

    public function withdraw(CmsCollection|CmsItem $record, int $revision, User $user): void
    {
        $this->retire($record, $revision, $user, false);
    }

    public function archive(CmsCollection|CmsItem $record, int $revision, User $user): void
    {
        $this->retire($record, $revision, $user, true);
    }

    private function retire(CmsRecord $record, int $revision, User $user, bool $archive): void
    {
        DB::transaction(function () use ($record, $revision, $user, $archive): void {
            $current = $this->lock($record, $revision, $user);
            if ($current instanceof CmsCollection) {
                if ($current->system_key) {
                    Fields::error('Built-in collections must remain available.');
                }
                if ($current->items()->whereNull('archived_at')->exists()) {
                    Fields::error('Archive this collection’s items first.');
                }
                foreach (CmsCollection::whereNull('archived_at')->whereKeyNot($current->id)->cursor() as $other) {
                    foreach ([$other->draft, $other->live] as $schema) {
                        if (in_array($current->id, array_column($schema['fields'] ?? [], 'collection_id'), true)) {
                            Fields::error('Remove the relationship in “'.$other->draft['name'].'” first.');
                        }
                    }
                }
            } else {
                $incoming = self::incoming($current);
                if ($incoming) {
                    Fields::error('Remove the published references in '.implode(', ', array_slice($incoming, 0, 5)).' first.');
                }
                if ($archive) {
                    $current->post_id = null;
                }
            }
            $current->live = null;
            $current->published_revision = null;
            if ($archive) {
                $current->archived_at = now();
            }
            $this->commit($current, $archive ? 'archive' : 'withdraw', $user);
        }, 3);
        $record->refresh();
    }

    public function restore(CmsCollection|CmsItem $record, int $revision, User $user, int $versionId): void
    {
        DB::transaction(function () use ($record, $revision, $user, $versionId): void {
            $current = $this->lock($record, $revision, $user, true);
            $version = $current->versions()->findOrFail($versionId);
            if ($current instanceof CmsCollection) {
                $current->draft = Fields::definition($current, $version->snapshot, true);
                Fields::compatible($current, $current->draft['fields'], false);
            } else {
                if ($current->collection->system_key === 'trips') {
                    Fields::error('Restore trips through their post history.');
                }
                $current->draft = $this->itemDraft($current->collection, $version->snapshot, false);
            }
            $current->archived_at = null;
            $this->commit($current, 'restore', $user);
        }, 3);
        $record->refresh();
    }

    /** Serialize definitions, item changes and reverse links per site. No global editor lock. */
    private function lock(CmsRecord $record, int $revision, User $user, bool $restore = false): CmsRecord
    {
        Gate::forUser($user)->authorize('edit-site');
        Site::query()->lockForUpdate()->findOrFail(Site::currentId());
        $current = $record->exists ? $record::query()->lockForUpdate()->findOrFail($record->id) : $record;
        if (($current->revision ?? 0) !== $revision) {
            $this->stale();
        }
        if (! $restore && $current->archived_at) {
            Fields::error('This record is archived. Restore a version first.');
        }

        return $current;
    }

    private function stale(): never
    {
        throw ValidationException::withMessages(['revision' => 'This changed in another tab. Your work has not replaced the newer version. Reload to compare before saving.']);
    }

    private function commit(CmsRecord $record, string $action, User $user): void
    {
        $before = $record->getOriginal();
        $record->revision = ($record->revision ?? 0) + 1;
        $record->save();
        $item = $record instanceof CmsItem;
        $fields = $item ? $record->collection->live['fields'] ?? [] : null;
        if ($item && in_array($action, ['publish', 'archive', 'withdraw'], true)) {
            $this->replaceReferences($record, $fields);
        }
        $record->versions()->make()->forceFill([
            'collection_id' => $item ? $record->collection_id : $record->id,
            'item_id' => $item ? $record->id : null,
            'user_id' => $user->id, 'revision' => $record->revision, 'action' => $action,
            'snapshot' => $record->draft, 'fields' => $fields,
        ])->save();
        event(new CatalogChanging($record, $action, $before));
    }

    private static function links(): Builder
    {
        return DB::table('cms_references')->where('site_id', Site::currentId());
    }

    public static function referencesPost(int $postId): bool
    {
        return self::links()->where('post_id', $postId)->lockForUpdate()->first() !== null;
    }

    /** @return array<string,string> Edit URL => title */
    public static function incoming(CmsItem $item): array
    {
        return self::sources(self::links()->where('item_id', $item->id));
    }

    /** @return array<string,string> Edit URL => title */
    public static function incomingForPost(int $postId): array
    {
        return self::sources(self::links()->where('post_id', $postId));
    }

    /** Resolve trip edit links by slug in one batch, even for a heavily referenced item. */
    private static function sources(Builder $references): array
    {
        $items = CmsItem::whereIn('id', $references->select('source_id'))
            ->get(['id', 'collection_id', 'post_id', 'live']);
        $posts = $items->pluck('post_id')->filter()->all();
        $slugs = $posts ? Post::whereKey($posts)->pluck('slug', 'id') : [];
        $uses = [];
        foreach ($items as $source) {
            $url = isset($slugs[$source->post_id])
                ? route('admin.posts.edit', $slugs[$source->post_id])
                : route('admin.collections.items.edit', [$source->collection_id, $source->id]);
            $uses[$url] = $source->live['values']['title'];
        }

        return $uses;
    }

    private function replaceReferences(CmsItem $item, array $fields): void
    {
        self::links()->where('source_id', $item->id)->delete();
        $rows = [];
        foreach ($fields as $field) {
            $id = $field['id'];
            $value = $item->live['values'][$id] ?? null;
            $targets = match ($field['type']) {
                'reference','post' => (array) $value,
                'link' => isset($value['post_id']) ? [$value['post_id']] : [],
                default => [],
            };
            foreach ($targets as $target) {
                $rows[] = ['site_id' => Site::currentId(), 'source_id' => $item->id, 'field_id' => $id,
                    'item_id' => $field['type'] === 'reference' ? $target : null, 'post_id' => $field['type'] !== 'reference' ? $target : null];
            }
        }
        foreach (array_chunk($rows, 150) as $chunk) {
            DB::table('cms_references')->insert($chunk);
        }
    }
}
