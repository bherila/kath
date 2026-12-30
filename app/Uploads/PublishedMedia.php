<?php

namespace App\Uploads;

use App\Models\Post;
use App\Models\Site;
use App\Models\SiteSettings;
use App\Models\Upload;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\DB;

final class PublishedMedia
{
    // Never traverse track block JSON here. It also contains the unselected route.
    public static function post(Post $post): void
    {
        $keys = [];
        if ($post->exists && $post->isPublished()) {
            $dom = HTMLDocument::createFromString('<!doctype html><html><body>'.($post->html ?? '').'</body></html>', LIBXML_NOERROR, 'UTF-8');
            foreach ($dom->querySelectorAll('img[src], img[srcset], a[href], div[data-track]') as $node) {
                if ($node->hasAttribute('data-track')) {
                    $keys[] = $node->getAttribute('data-track');
                }
                foreach (['src', 'srcset', 'href'] as $attr) {
                    $value = $node->getAttribute($attr);
                    if (! $value) {
                        continue;
                    }
                    foreach ($attr === 'srcset' ? explode(',', $value) : [$value] as $source) {
                        if (preg_match('~^/(?:media|tracks|files)/('.Upload::KEY_PATTERN.')(?:[./?#]|$)~D', trim($source), $matches)) {
                            $keys[] = $matches[1];
                        }
                    }
                }
            }
            $keys[] = $post->cover['key'] ?? null;
        }
        self::replace('post-'.$post->id, $keys);
    }

    public static function replace(string $owner, array $keys): void
    {
        $site = Site::currentId();
        $query = DB::table('published_media')->where(['site_id' => $site, 'owner' => $owner]);
        $prior = DeliveryCopy::enabled() ? $query->pluck('asset')->all() : [];
        $query->delete();
        $rows = [];
        foreach (array_unique($keys) as $asset) {
            if (is_string($asset) && preg_match('/^'.Upload::KEY_PATTERN.'$/D', $asset)) {
                $rows[] = ['site_id' => $site, 'owner' => $owner, 'asset' => $asset];
            }
        }
        foreach (array_chunk($rows, 300) as $chunk) {
            DB::table('published_media')->insert($chunk);
        }
        DeliveryCopy::schedule([...$prior, ...array_column($rows, 'asset')]);
    }

    public static function visible(string $asset): bool
    {
        return DB::table('published_media')->where(['site_id' => Site::currentId(), 'asset' => $asset])->exists() || SiteSettings::usesUpload($asset);
    }
}
