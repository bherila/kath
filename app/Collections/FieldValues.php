<?php

namespace App\Collections;

use App\Models\CmsItem;
use App\Models\Post;
use App\Models\SiteSettings;
use App\Models\Upload;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class FieldValues
{
    public static function blank(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }

    /** Defaults prefill new records. They never implicitly rewrite previously blank values. */
    public static function defaults(array $fields): array
    {
        return array_column($fields, 'default', 'id');
    }

    public static function fromForm(array $fields, array $input): array
    {
        foreach ($fields as $field) {
            $id = $field['id'];
            $value = $input[$id] ?? null;
            if (! is_array($value)) {
                continue;
            }
            if ($field['type'] === 'gallery') {
                $input[$id] = array_values(array_filter($value, fn ($row) => ! empty($row['key'])));
            } elseif (in_array($field['type'], ['image', 'file', 'track'], true) && empty($value['key'])) {
                unset($input[$id]);
            } elseif ($field['type'] === 'link') {
                $input[$id] = array_filter($value, fn ($part) => ! self::blank($part));
            }
        }

        return $input;
    }

    /**
     * Normalize transport values once. Empty optional values are absent, never placeholders.
     *
     * @param  list<int>  $together  Items being published at the same time, which these values may link to
     */
    public static function normalize(array $fields, array $input, bool $publishing, array $together = []): array
    {
        if (array_diff_key($input, array_column($fields, null, 'id'))) {
            Fields::error('The fields have changed. Reload before saving. No values were changed.');
        }
        $values = [];
        $media = [];
        $tracks = [];
        $posts = [];
        $targets = [];
        foreach ($fields as $field) {
            $id = $field['id'];
            $value = $input[$id] ?? null;
            if (self::blank($value)) {
                if ($id === 'title' || ($publishing && ($field['required'] ?? false))) {
                    self::invalid($field, 'is required.');
                }

                continue;
            }
            $type = $field['type'];
            $multiple = $field['multiple'] ?? false;
            $options = $id === 'categories' ? array_keys(SiteSettings::categories()) : ($field['options'] ?? []);
            $rules = match ($type) {
                'text' => ['string', $id === 'title' ? 'max:150' : 'max:500'],
                'long_text' => ['string', 'max:50000'],
                'number' => $id === 'elevation' ? ['integer', 'between:1,29032'] : ['numeric', 'regex:/^-?\d{1,15}(\.\d{1,10})?$/D'],
                'date' => ['date_format:Y-m-d'],
                'datetime' => ['date_format:Y-m-d\TH:i'],
                'choice' => ['string', Rule::in($options)],
                'multi_choice' => ['array', 'list', 'max:120'],
                'boolean' => ['boolean'],
                'image' => ['array:key,alt,focus,width,height,widths'],
                'gallery' => ['array', 'list', 'max:60'],
                'file' => ['array:key'],
                'link' => ['array:post_id,url', 'size:1'],
                'location' => ['string', 'max:100', function (string $attribute, mixed $value, \Closure $fail): void {
                    if (Location::parse($value) === null) {
                        $fail('Enter latitude, longitude, such as 39.1178, -106.4454.');
                    }
                }],
                'track' => ['array:key,ends'],
                'reference','post' => $multiple ? ['array', 'list', 'max:200'] : ['integer', 'min:1'],
            };
            $checks = ['value' => ['required', ...$rules]];
            if ($type === 'multi_choice') {
                $checks['value.*'] = ['required', 'distinct:strict', 'string', Rule::in($options)];
            }
            if ($type === 'link') {
                $checks['value.post_id'] = ['sometimes', 'required', 'integer', 'min:1'];
                $checks['value.url'] = ['sometimes', 'required', 'string', 'url:https,http', 'max:2048'];
            }
            if ($multiple) {
                $checks['value.*'] = ['required', 'integer', 'min:1', 'distinct'];
            }
            if ($type === 'gallery') {
                $checks['value.*'] = ['array:key,alt'];
            }
            if (in_array($type, ['image', 'gallery', 'file', 'track'], true)) {
                $prefix = $type === 'gallery' ? 'value.*.' : 'value.';
                $checks[$prefix.'key'] = ['required', 'string', 'regex:/^'.Upload::KEY_PATTERN.'$/D'];
                $checks[$prefix.'alt'] = ['nullable', 'string', 'max:500'];
                $checks[$prefix.'focus'] = ['sometimes', Rule::in(['start', 'center', 'end'])];
                $checks[$prefix.'ends'] = ['sometimes', Rule::in(['hidden', 'shown'])];
            }
            $validator = Validator::make(['value' => $value], $checks);
            if ($validator->fails()) {
                self::invalid($field, $validator->errors()->first());
            }
            switch ($type) {
                case 'number':
                    // Preserve user-entered decimal precision instead of passing through float.
                    $value = str_contains((string) $value, '.') ? (string) $value : (int) $value;
                    break;
                case 'boolean':
                    $value = (bool) $value;
                    break;
                case 'image':
                case 'gallery':
                case 'file':
                    $images = [];
                    foreach (($type === 'gallery' ? $value : [$value]) as $image) {
                        $media[$image['key']][$type === 'file' ? 'file' : 'photo'] = true;
                        $images[] = ['key' => $image['key']] + ($type === 'file' ? [] : ['alt' => $image['alt'] ?? '']) +
                            (isset($image['focus']) ? ['focus' => $image['focus']] : []);
                    }
                    $value = $type === 'gallery' ? $images : $images[0];
                    break;
                case 'location':
                    $value = Location::text(Location::parse($value));
                    break;
                case 'track':
                    $media[$value['key']]['track'] = true;
                    $value = ['key' => $value['key'], 'ends' => $value['ends'] ?? 'hidden'];
                    if ($publishing) {
                        $tracks[$value['key']][$value['ends']] = $field;
                    }
                    break;
                case 'link':
                    if (isset($value['post_id'])) {
                        $value['post_id'] = (int) $value['post_id'];
                        $posts[$value['post_id']] = true;
                    }
                    break;
                case 'post':
                case 'reference':
                    $ids = array_map('intval', (array) $value);
                    foreach ($ids as $key) {
                        if ($type === 'post') {
                            $posts[$key] = true;
                        } else {
                            $targets[$field['collection_id']][$key] = true;
                        }
                    }
                    $value = $multiple ? $ids : $ids[0];
                    break;
            }
            $values[$id] = $value;
        }

        if ($posts && Post::whereKey(array_keys($posts))->when($publishing, fn ($q) => $q->published())->orderBy('id')->lockForUpdate()->get(['id'])->count() !== count($posts)) {
            Fields::error('A linked page or post is missing or unpublished. Check the links and try again.');
        }
        if ($targets) {
            $ids = array_unique(array_merge(...array_map('array_keys', $targets)));
            $found = CmsItem::whereNull('archived_at')->whereKey($ids)
                ->when($publishing, fn ($q) => $q->where(fn ($q) => $q->whereNotNull('live')->orWhereIn('id', $together)))
                ->orderBy('id')->lockForUpdate()->get(['id', 'collection_id'])->groupBy('collection_id');
            foreach ($targets as $collection => $needed) {
                if (array_diff(array_keys($needed), $found->get($collection, collect())->pluck('id')->all())) {
                    Fields::error('A related item is missing, in another collection or unpublished. Check its status.');
                }
            }
        }
        if ($media) {
            foreach (Upload::whereIn('key', array_keys($media))->orderBy('id')->lockForUpdate()->get(['key', 'kind', 'track']) as $upload) {
                foreach ($tracks[$upload->key] ?? [] as $ends => $field) {
                    if ($upload->kind === 'track' && ! $upload->shownTrack($ends)) {
                        self::invalid($field, 'never gets far from its start and end, so hiding them leaves nothing to show.');
                    }
                }
                if (isset($media[$upload->key][$upload->kind]) && count($media[$upload->key]) === 1) {
                    unset($media[$upload->key]);
                }
            }
            if ($media) {
                Fields::error('Choose an available image, attachment or track from this site’s library.');
            }
        }

        return $values;
    }

    private static function invalid(array $field, string $reason): never
    {
        throw ValidationException::withMessages(['values.'.$field['id'] => $field['label'].' · '.$reason]);
    }
}
