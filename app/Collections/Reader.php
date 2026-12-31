<?php

namespace App\Collections;

use App\Models\CmsCollection;
use App\Models\CmsItem;
use App\Models\Post;
use App\Models\Upload;
use App\View\Tags;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class Reader
{
    /** Only validated field IDs from the published schema can become JSON paths. */
    public function items(CmsCollection $owner, array $design, ?int $limit = null): Collection
    {
        $fields = array_column($owner->live['fields'], null, 'id');
        $query = $owner->items()->whereNotNull('live')->whereNull('archived_at');
        $column = static function (string $id) use ($fields) {
            $key = 'live->values->'.$id;
            if (($fields[$id]['type'] ?? null) !== 'number') {
                return $key;
            }
            $sql = DB::connection()->getQueryGrammar()->wrap($key);

            return DB::raw("CAST($sql AS DECIMAL(26,10))");
        };
        if ($filter = $design['filter'] ?? null) {
            $value = $design['match'];
            if ($fields[$filter]['type'] === 'boolean') {
                $value = (bool) (int) $value;
            }
            $query->where($column($filter), $design['operator'], $value);
        }

        return $query->orderBy($column($design['sort']), $design['direction'])->orderBy('id')->limit($limit ?? (int) $design['limit'])->get();
    }

    /** Load all referenced labels and destinations once, including images in repeaters. */
    public function rows(CmsCollection $collection, Collection $items, array $design, bool $card): array
    {
        $lines = array_filter($design['lines'], fn ($line) => ! $card || ! empty($line['card']));
        $fields = array_column($collection->live['fields'], null, 'id');
        $postIds = $images = [];
        $itemIds = $items->pluck('id')->all();
        foreach ($items as $item) {
            if ($item->post_id) {
                $postIds[] = $item->post_id;
            }
            foreach ($lines as $line) {
                $id = $line['field'];
                $value = $item->live['values'][$id] ?? null;
                if ($value === null) {
                    continue;
                }
                switch ($fields[$id]['type'] ?? null) {
                    case 'post':array_push($postIds, ...(array) $value);
                        break;
                    case 'reference':array_push($itemIds, ...(array) $value);
                        break;
                    case 'link':if (isset($value['post_id'])) {
                        $postIds[] = $value['post_id'];
                    }break;
                    case 'file':case 'image':case 'track':$images[] = $value['key'];
                        break;
                    case 'gallery':array_push($images, ...array_column($value, 'key'));
                        break;
                }
            }
        }
        $related = CmsItem::whereKey(array_unique($itemIds))->whereNotNull('live')->get()->keyBy('id');
        array_push($postIds, ...$related->pluck('post_id')->filter()->all());
        $posts = Post::published()->whereKey(array_unique($postIds))->get(['id', 'title', 'slug', 'page_path'])->keyBy('id');
        $urls = Presentation::addresses()->whereIn('item_id', $itemIds)->where('current', true)->pluck('path', 'item_id');
        $uploads = Upload::whereIn('key', $images)->get()->keyBy('key');
        $destination = fn ($item) => $item->post_id ? $posts->get($item->post_id)?->publicPath() : $urls->get($item->id);
        $rows = [];
        foreach ($items as $item) {
            $values = $item->live['values'];
            $parts = [];
            foreach ($lines as $line) {
                $id = $line['field'];
                $value = $values[$id] ?? null;
                $type = $fields[$id]['type'] ?? null;
                if (! $type || FieldValues::blank($value)) {
                    continue;
                }
                $content = [];
                switch ($type) {
                    case 'image':case 'gallery':
                        foreach ($type === 'image' ? [$value] : $value as $image) {
                            if ($asset = $uploads->get($image['key'])) {
                                $content[] = ['image' => $asset->forBlock() + $image];
                            }
                        }
                        break;
                    case 'file':
                        if ($file = $uploads->get($value['key'])) {
                            $content[] = ['url' => route('files', $file->key, false), 'text' => $file->name];
                        }
                        break;
                    case 'location':
                        // Repeated cards say where it is. A map each would be too many.
                        $content[] = $card ? ['text' => $value] : ['place' => $value];
                        break;
                    case 'track':
                        if ($track = $uploads->get($value['key'])?->shownTrack($value['ends'])) {
                            $track['facts'] = self::trackFacts($track);
                            $content[] = $card ? ['text' => implode(' · ', $track['facts'])] : ['track' => $track + ['ends' => $value['ends']]];
                        }
                        break;
                    case 'reference':
                        foreach ((array) $value as $ref) {
                            if ($target = $related->get($ref)) {
                                $content[] = ['text' => $target->live['values']['title'], 'url' => $destination($target)];
                            }
                        }
                        break;
                    case 'link':case 'post':
                        if (isset($value['url'])) {
                            $content[] = ['text' => $value['url'], 'url' => $value['url']];
                        } else {
                            foreach ((array) ($value['post_id'] ?? $value) as $ref) {
                                if ($post = $posts->get($ref)) {
                                    $content[] = ['text' => $post->title, 'url' => $post->publicPath()];
                                }
                            }
                        }
                        break;
                    case 'long_text':
                        if ($id === 'summary' && $collection->system_key === 'trips' && $ids = array_diff(MetaPattern::ids($value), ['summary'])) {
                            $value = MetaPattern::replace($value, Tags::itemValues($collection, $item, $ids));
                        }
                        $content[] = ['markdown' => Str::markdown($value, ['html_input' => 'strip', 'allow_unsafe_links' => false])];
                        break;
                    default:
                        $content[] = ['text' => match ($type) {
                            'boolean' => $value ? 'Yes' : 'No',
                            'number' => is_int($value) ? number_format($value) : $value,
                            'date','datetime' => Carbon::parse($value)->format($type === 'date' ? 'M j, Y' : 'M j, Y H:i'),
                            'choice', 'multi_choice' => ChoiceLabels::display($fields[$id], $value),
                            default => $value,
                        }];
                }
                if ($content) {
                    $parts[] = ['field' => $id, 'before' => $line['before'] ?? '', 'after' => $line['after'] ?? '', 'content' => $content];
                }
            }
            $rows[] = ['id' => $item->id, 'title' => $values['title'], 'url' => $destination($item), 'parts' => $parts];
        }

        return $rows;
    }

    /** The same figures and units that a new Map block starts with. */
    private static function trackFacts(array $track): array
    {
        $miles = rtrim(rtrim(number_format($track['distance'] / 1609.344, 1), '0'), '.');
        $feet = fn (int $meters): string => number_format(round($meters / 0.3048)).' ft';

        return array_filter([
            'Distance' => $miles.($miles === '1' ? ' mile' : ' miles'),
            'Elevation gain' => $track['gain'] === null ? null : $feet($track['gain']),
            'Highest point' => $track['high'] === null ? null : $feet($track['high']),
        ]);
    }
}
