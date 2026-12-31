<?php

namespace App\Uploads;

use App\Models\CmsItem;
use App\Models\CmsVersion;
use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MediaUsage
{
    /** @var array<string, array<string, true|array{label: string, title: string, url: string, history: bool}>> */
    private array $uses = [];

    /** @var array<string, string> Both public track addresses belong to one upload. */
    private array $aliases = [];

    /** @return list<string> */
    private static function keys(?array $blocks, ?string $html, ?bool &$tracks = null): array
    {
        $keys = [];
        $tracks = false;
        $find = static function (string $value) use (&$keys, &$tracks): void {
            $tracks = $tracks || str_contains($value, 'data-track=') || str_contains($value, '/tracks/');
            preg_match_all('~(?:/(?:media|files|tracks)/|data-track=")('.Upload::KEY_PATTERN.')(?![a-z0-9])~', $value, $matches);
            foreach ($matches[1] as $key) {
                $keys[$key] = true;
            }
        };
        $find($html ?? '');
        if ($blocks) {
            array_walk_recursive($blocks, static function (mixed $value, int|string $name) use (&$keys, $find): void {
                if (is_string($value)) {
                    if ($name === 'key') {
                        $keys[$value] = true;
                    } else {
                        $find($value);
                    }
                }
            });
        }

        return array_keys($keys);
    }

    /** Lock the same rows as removal, even if validation happened before the delete. */
    public static function hold(?array $blocks, ?string $html, ?array $cover = null): void
    {
        $keys = self::keys($blocks, $html, $tracks);
        if ($cover) {
            $keys[] = $cover['key'];
        }
        if (! $keys) {
            return;
        }
        $query = Upload::withTrashed()->whereIn('key', $keys);
        if ($tracks) {
            $query->orWhereIn('track->hidden->key', $keys)->orWhereIn('track->whole->key', $keys);
        }

        // This must be a locking read, even for rows that are still active.
        $locked = $query->orderBy('id')->lockForUpdate()->get(['key', 'kind', 'deleted_at', 'track']);
        if ($cover && ! $locked->contains(fn ($upload) => $upload->key === $cover['key'] && $upload->kind === 'photo' && ! $upload->trashed())) {
            throw ValidationException::withMessages(['cover.key' => 'The cover image is unavailable. Choose another image.']);
        }
        $missing = array_fill_keys($keys, true);
        foreach ($locked as $upload) {
            unset($missing[$upload->key]);
            foreach (array_filter($upload->track ?? []) as $variant) {
                unset($missing[$variant['key']]);
            }
            if ($upload->trashed()) {
                throw ValidationException::withMessages(['media' => 'This content uses deleted media. Choose another upload before saving.']);
            }
        }
        if ($missing) {
            throw ValidationException::withMessages(['media' => 'This content refers to unavailable media. Choose an upload from this site.']);
        }
    }

    /** Scan in batches once per library view, not once per thumbnail. */
    public static function scan(?Upload $only = null): self
    {
        $index = new self;
        $tracks = $only ? [$only] : Upload::where('kind', 'track')->select('key', 'track')->cursor();
        foreach ($tracks as $track) {
            foreach (array_filter($track->track ?? []) as $variant) {
                $index->aliases[$variant['key']] = $track->key;
            }
        }
        if ($preview = SiteSettings::previewKey()) {
            $index->record([$preview], $only, 'settings', 'Settings', 'Default preview image', 'admin.settings.show', ['sharing']);
        }

        foreach (Post::select('id', 'title', 'slug', 'published_at', 'draft', 'draft_html', 'html', 'draft_details', 'cover')->lazyById(12) as $post) {
            if ($post->cover && $post->isPublished()) {
                $index->record([$post->cover['key']], $only, "cover-live-$post->id", 'Live cover', $post->title, 'admin.posts.edit', [$post->slug]);
            }
            $cover = $post->draftCopy()->cover;
            if ($cover && (! $post->isPublished() || $cover['key'] !== ($post->cover['key'] ?? null))) {
                $index->record([$cover['key']], $only, "cover-draft-$post->id", 'Draft cover', $post->draft_details['title'] ?? $post->title, 'admin.posts.edit', [$post->slug]);
            }
            if ($post->isPublished()) {
                $index->record(self::keys(null, $post->html), $only, "live-$post->id", 'Live', $post->title, 'admin.posts.edit', [$post->slug]);
            }
            $index->record(self::keys($post->draft, $post->draft_html), $only, "draft-$post->id", 'Draft',
                $post->draft_details['title'] ?? $post->title, 'admin.posts.editor', [$post->slug]);
        }

        // A live gallery may have no HTML yet. Its authoritative blocks are on the latest matching publication.
        $versions = DB::table('post_versions as v')->join('posts as p', 'v.post_id', '=', 'p.id')->where('v.site_id', Site::currentId())->where('p.site_id', Site::currentId())
            ->select('v.id', 'v.details', 'v.blocks', 'v.html', 'v.published', 'p.published_at', 'p.cover as live_cover', 'v.post_id', 'p.title', 'p.slug')
            ->selectRaw("v.html = coalesce(p.html, '') as matches_live");
        $seen = [];
        foreach ($versions->lazyByIdDesc(20, 'v.id', 'id') as $version) {
            $live = $version->published && ! isset($seen[$version->post_id]) && $version->published_at && $version->matches_live;
            if ($version->published) {
                $seen[$version->post_id] = true;
            }
            $keys = self::keys(json_decode($version->blocks, true, flags: JSON_THROW_ON_ERROR), $version->html);
            $cover = json_decode($version->details ?? 'null', true, flags: JSON_THROW_ON_ERROR)['cover'] ?? null;
            // A details-only change can leave the HTML identical across versions.
            if ($cover && (! $live || $cover['key'] !== (json_decode($version->live_cover ?? 'null', true)['key'] ?? null))) {
                $index->record([$cover['key']], $only, "version-$version->id", 'Earlier version #'.$version->id, $version->title,
                    'admin.posts.versions.show', [$version->slug, $version->id], true);
            }
            if ($live) {
                $index->record($keys, $only, "live-$version->post_id", 'Live', $version->title, 'admin.posts.edit', [$version->slug]);
            } else {
                $index->record($keys, $only, "version-$version->id", 'Earlier version #'.$version->id, $version->title,
                    'admin.posts.versions.show', [$version->slug, $version->id], true);
            }
        }

        // Index item values and their versions once per scan, independent of thumbnail count.
        foreach (CmsItem::whereNull('archived_at')->lazyById(80) as $record) {
            foreach (['draft', 'live'] as $state) {
                $values = $record->{$state}['values'] ?? [];
                $index->record(self::keys($values, null), $only, "collection-$state-$record->id", ucfirst($state).' item', $values['title'] ?? 'Item',
                    'admin.collections.items.edit', [$record->collection_id, $record->id]);
            }
        }
        foreach (CmsVersion::whereNotNull('item_id')->select('id', 'item_id', 'collection_id', 'snapshot')->lazyById(80) as $snapshot) {
            $values = $snapshot->snapshot['values'] ?? [];
            $index->record(self::keys($values, null), $only, "item-version-$snapshot->id", 'Earlier item version #'.$snapshot->id, $values['title'] ?? 'Item',
                'admin.collections.review', [$snapshot->collection_id, $snapshot->item_id], true);
        }

        return $index;
    }

    private function record(array $keys, ?Upload $only, string $id, string $label, string $title, string $route, array $params, bool $history = false): void
    {
        foreach ($keys as $key) {
            $key = $this->aliases[$key] ?? $key;
            if (! $only || $only->key === $key) {
                // The overview needs only unique counts, not every historical URL or title.
                $this->uses[$key][$id] = $only ? [
                    'label' => $label, 'title' => $title, 'url' => route($route, $params), 'history' => $history,
                ] : true;
            }
        }
    }

    public function usedKeys(): array
    {
        return array_keys($this->uses);
    }

    public function forUpload(Upload $upload): array
    {
        return array_values($this->uses[$upload->key] ?? []);
    }
}
