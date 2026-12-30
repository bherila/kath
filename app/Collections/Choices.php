<?php

namespace App\Collections;

use App\Models\CmsItem;
use App\Models\Post;
use App\Models\Upload;

/** Load only the kinds a form needs, once per kind across all its fields. */
final class Choices
{
    public static function forFields(array $fields): array
    {
        $types = array_column($fields, 'type');
        $relationships = array_filter(array_column($fields, 'collection_id'));
        $records = $relationships ? CmsItem::whereIn('collection_id', $relationships)->whereNull('archived_at')
            ->orderBy('id')->get(['id', 'collection_id', 'draft', 'published_revision'])->groupBy('collection_id') : collect();
        $choices = [];
        foreach ($records as $collection => $items) {
            $choices[$collection] = $items->mapWithKeys(fn ($item) => [$item->id => $item->draft['values']['title'].($item->published_revision === null ? ' · Draft' : '')])->sort()->all();
        }
        if (array_intersect($types, ['post', 'link'])) {
            $choices['posts'] = Post::orderBy('title')->get(['id', 'title', 'draft_details', 'published_at'])
                ->mapWithKeys(fn ($post) => [$post->id => ($post->draft_details['title'] ?? $post->title).($post->isPublished() ? '' : ' · Draft')])->all();
        }
        $kinds = [];
        if (array_intersect($types, ['image', 'gallery'])) {
            $kinds[] = 'photo';
        }
        if (in_array('file', $types, true)) {
            $kinds[] = 'file';
        }
        if ($kinds) {
            $choices['uploads'] = Upload::whereIn('kind', $kinds)->orderBy('name')->get(['key', 'kind', 'name', 'widths'])->groupBy('kind');
        }

        return $choices;
    }

    public static function scalar(mixed $value): string
    {
        return is_bool($value) ? (string) (int) $value : (is_scalar($value) ? (string) $value : '');
    }
}
