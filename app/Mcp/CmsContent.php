<?php

namespace App\Mcp;

use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\CmsRecord;
use App\Models\LayoutPart;
use App\Models\Post;
use App\Models\Site;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class CmsContent
{
    private static function query(string $kind): Builder
    {
        return match ($kind) {
            'page' => Post::whereNotNull('page_path'),
            'post' => Post::whereNull('page_path'),
            'collection' => CmsCollection::whereNull('archived_at'),
            'item' => CmsItem::whereNull('archived_at')->whereHas('collection', fn ($q) => $q->whereNull('archived_at')),
            'component', 'template' => LayoutPart::where('kind', $kind),
        };
    }

    public static function listing(array $args): array
    {
        $query = self::query($args['kind']);
        if (isset($args['collection_id'])) {
            if ($args['kind'] !== 'item') {
                throw ValidationException::withMessages(['kind' => 'Only items belong to collections.']);
            }
            $query->where('collection_id', $args['collection_id']);
        }
        if (in_array($args['kind'], ['page', 'post'], true)) {
            // Listing never needs the (potentially megabyte-sized) editor blocks and HTML.
            $query->select(['id', 'page_path', 'draft_revision', 'title', 'draft_details', 'published_at']);
        }
        $limit = $args['limit'] ?? 20;
        $records = $query->where('id', '>', $args['after'] ?? 0)->orderBy('id')->limit($limit + 1)->get();
        $items = $records->take($limit)->map(fn ($record) => self::summary($record));

        return ['site' => Site::urlRoot(), 'items' => $items->all(), 'next_after' => $records->count() > $limit ? $items->last()['id'] : null];
    }

    public static function find(array $args, bool $lock = false): Post|CmsRecord|LayoutPart
    {
        return self::query($args['kind'])->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($args['id']);
    }

    private static function summary(Post|CmsRecord|LayoutPart $record): array
    {
        $base = ['id' => $record->id, 'revision' => $record instanceof Post ? $record->draft_revision : $record->revision];
        if ($record instanceof Post) {
            return $base + ['kind' => $record->isPage() ? 'page' : 'post', 'title' => $record->draftCopy()->title, 'published' => $record->isPublished()];
        }
        if ($record instanceof LayoutPart) {
            return $base + ['kind' => $record->kind, 'title' => $record->name, 'published' => $record->published !== null];
        }

        return $base + ['status' => $record->status(), 'published_revision' => $record->published_revision] + ($record instanceof CmsItem
            ? ['kind' => 'item', 'title' => $record->draft['values']['title'] ?? '', 'collection_id' => $record->collection_id, 'post_id' => $record->post_id]
            : ['kind' => 'collection', 'title' => $record->draft['name'], 'system_key' => $record->system_key]);
    }

    /** Limit reads to editor-facing content, excluding user and installation metadata. */
    public static function describe(Post|CmsRecord|LayoutPart $record): array
    {
        $data = ['site' => Site::urlRoot()] + self::summary($record);
        if ($record instanceof Post) {
            return $data + [
                'draft' => ['blocks' => $record->draft ?? [], 'html' => $record->draft_html ?? $record->html ?? ''],
                'details' => $record->draftCopy()->details(),
                'live' => $record->isPublished() ? ['details' => $record->details(), 'html' => $record->html] : null,
            ];
        }
        if ($record instanceof LayoutPart) {
            return $data + ['draft' => ['name' => $record->name, 'nodes' => $record->draft], 'live' => $record->published];
        }

        return $data + ['draft' => $record->draft, 'live' => $record->live]
            + ($record instanceof CmsItem ? ['schema_revision' => $record->collection->published_revision] : []);
    }
}
