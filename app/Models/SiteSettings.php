<?php

namespace App\Models;

use App\Rules\CategoryChanges;
use App\Rules\MetaTags;
use App\Uploads\DeliveryCopy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SiteSettings
{
    public const LIGHT = '#1f5a4c';

    public const DARK = '#7cc7b1';

    /** Read only when needed, once per request. Artisan can boot before the table exists. */
    public static function read(): array
    {
        return request()->attributes->get(self::class.':'.Site::currentId()) ?? self::remember(DB::table('site_settings')->where('site_id', Site::currentId())->firstOrFail());
    }

    /** Shared by content writes from validation through commit. Settings saves take the exclusive lock. */
    public static function lock(): array
    {
        return self::remember(DB::table('site_settings')->where('site_id', Site::currentId())->sharedLock()->firstOrFail());
    }

    private static function remember(object $row): array
    {
        $settings = [
            'revision' => (int) $row->revision, 'preview_key' => $row->preview_key,
        ] + json_decode($row->settings ?? '{}', true, flags: JSON_THROW_ON_ERROR) + [
            'name' => config('site.name'), 'tagline' => config('site.tagline'), 'categories' => config('site.categories'),
            'palette' => 'custom',
            'accent_light' => self::LIGHT, 'accent_dark' => self::DARK,
            'social' => [], 'description' => null, 'preview_width' => null,
            'title_format' => '{page} · {site}', 'tags' => [],
        ];
        request()->attributes->set(self::class.':'.Site::currentId(), $settings);

        return $settings;
    }

    /** @return array<string,string> Address to label in display order */
    public static function categories(): array
    {
        return self::read()['categories'];
    }

    public static function previewKey(): ?string
    {
        // A deletion must read the current value again under the upload lock.
        return DB::table('site_settings')->where('site_id', Site::currentId())->value('preview_key');
    }

    public static function usesUpload(string $key): bool
    {
        return self::previewKey() === $key;
    }

    public static function save(array $data): void
    {
        DB::transaction(function () use ($data): void {
            $row = DB::table('site_settings')->where('site_id', Site::currentId())->lockForUpdate()->firstOrFail();
            if ((int) $data['revision'] !== (int) $row->revision) {
                throw ValidationException::withMessages(['revision' => 'Settings changed in another tab. Reload this page before saving.']);
            }

            $key = $data['preview_key'] ?? null;
            $photo = $key ? Upload::query()->where('key', $key)->where('kind', 'photo')->lockForUpdate()->first() : null;
            if ($key && ! $photo?->widths) {
                throw ValidationException::withMessages(['preview_key' => 'Choose an available photo from the media library.']);
            }

            DeliveryCopy::schedule([$row->preview_key, $key]);
            $categories = array_column($data['categories'], 'label', 'slug');
            CategoryChanges::check(self::remember($row)['categories'], $categories);
            $settings = [
                'name' => $data['name'], 'tagline' => $data['tagline'], 'description' => $data['description'] ?? null,
                'palette' => $data['palette'] ?? self::remember($row)['palette'],
                'accent_light' => $data['accent_light'], 'accent_dark' => $data['accent_dark'],
                'social' => $data['social'] ?? [], 'categories' => $categories,
                'preview_width' => $photo ? max($photo->widths) : null,
                'title_format' => $data['title_format'] ?? self::remember($row)['title_format'],
                'tags' => array_key_exists('meta_tags', $data) ? MetaTags::parse($data['meta_tags']) : self::remember($row)['tags'],
            ];
            DB::table('site_settings')->where('site_id', Site::currentId())->update([
                'settings' => json_encode($settings, JSON_THROW_ON_ERROR),
                'preview_key' => $key, 'revision' => $row->revision + 1,
            ]);
        }, 3);
        request()->attributes->remove(self::class.':'.Site::currentId());
    }
}
