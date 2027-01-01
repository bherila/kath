<?php

namespace App\Health;

use App\Models\Post;
use App\Models\Site;
use App\Models\SiteMenu;
use App\Models\SiteSettings;
use App\Models\Upload;
use Dom\HTMLDocument;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** One local scan per report. Only the scheduled command consumes external URLs. */
final class ContentHealth
{
    private array $issues = [];

    private array $incoming = [];

    private array $paths = [];

    private array $failed = [];

    private array $external = [];

    private bool $publishedOnly = false;

    public function report(): array
    {
        $this->publishedOnly = false;
        $this->issues = [];
        $this->paths = $this->publicPaths();
        $this->incoming = array_fill_keys(DB::table('published_page_links')->where('published_page_links.site_id', Site::currentId())->pluck('target_id')->all(), true);
        $this->incoming += array_fill_keys(SiteMenu::publishedTargetIds(), true);
        $this->incoming += array_fill_keys(SiteSettings::categoryPages(), true);
        $this->failed = DB::table('external_link_checks')->where('external_link_checks.site_id', Site::currentId())->where('failed_days', '>=', 3)->pluck('failed_days', 'url_hash')->all();
        $this->scan();

        // Both automatic and featured trip lists only target posts. Only standalone
        // pages can be orphans, so no list queries or draft dependencies belong here.
        foreach (Post::query()->published()->where('page_path', '!=', '/')->get(['id', 'title', 'page_path']) as $page) {
            if (! isset($this->incoming[$page->id])) {
                $this->flag('Unlinked page', $page->id, $page->title, $page->page_path, 'Add to menu',
                    route('admin.menus.index', ['page' => $page->id]));
            }
        }

        return $this->issues;
    }

    /** @return array{open: array, ignored: array} Also keeps the count shown in the editing menu. */
    public function review(): array
    {
        $issues = $this->report();
        $ignored = array_fill_keys(DB::table('ignored_health_issues')->where('site_id', Site::currentId())->pluck('fingerprint')->all(), true);
        $open = array_diff_key($issues, $ignored);
        Cache::put(self::countKey(), count($open), now()->addDays(2));

        return ['open' => $open, 'ignored' => array_intersect_key($issues, $ignored)];
    }

    /** As of the last review, so that opening another screen never waits for a scan. */
    public static function openCount(): int
    {
        return (int) Cache::get(self::countKey());
    }

    private static function countKey(): string
    {
        return 'site.'.Site::currentId().'.health.open';
    }

    /** @return array<string,string> SHA-256 to URL. Never send draft addresses to a remote host. */
    public function publishedLinks(): array
    {
        $this->publishedOnly = true;
        $this->external = [];
        $this->failed = [];
        $this->scan();

        return $this->external;
    }

    private function scan(): void
    {
        // Keep individual HTML bodies bounded. Do not load block trees or version history.
        $query = Post::query()->select(['id', 'title', 'slug', 'page_path', 'html', 'published_at']);
        if ($this->publishedOnly) {
            $query->published()->where('html', 'like', '%href=%');
        } else {
            $query->addSelect(['cover', 'draft_html', 'draft_revision', 'published_revision', 'draft_details', 'draft_changed_at', 'updated_at', 'created_at']);
        }
        foreach ($query->lazyById(20) as $entry) {
            if (! $this->publishedOnly) {
                $draft = $entry->draftCopy();
                foreach (['Published' => $entry->isPublished() ? $entry->cover : null, 'Draft' => $draft->cover] as $state => $cover) {
                    if ($cover && trim($cover['alt']) === '') {
                        $this->flag('Missing alt text', $entry->id, $draft->title.' · '.$state, 'Cover image needs a description.', 'Add alt text', route('admin.posts.edit', $entry), 'cover|'.$cover['key']);
                    }
                }
            }
            if ($entry->isPublished()) {
                $this->body($entry, (string) $entry->html, true);
            }
            if ($this->publishedOnly || ($entry->isPublished() && ! $entry->hasUnpublishedChanges())) {
                continue;
            }
            $draft = $entry->draftCopy();
            $this->body($draft, (string) $draft->draft_html, false);
            $changed = $entry->draft_changed_at ?? $entry->updated_at ?? $entry->created_at;
            if ($changed?->lte(now()->subDays(14))) {
                $this->flag('Unpublished changes', $entry->id, $draft->title, 'Last edited '.$changed->format('M j, Y'),
                    'Review changes', route('admin.posts.review', $entry), (string) $entry->draft_revision);
            }
        }

        foreach (SiteMenu::externalLinks() as $url) {
            $this->link($url, null, 'Navigation', 'admin.menus.index');
        }
        foreach (SiteSettings::read()['social'] as $social) {
            $this->link($social['url'], null, 'Social links', 'admin.settings.show', parameter: 'social');
        }
    }

    private function body(Post $entry, string $html, bool $live): void
    {
        if ($html === '') {
            return;
        }
        $doc = HTMLDocument::createFromString('<!doctype html><body>'.$html.'</body>', LIBXML_NOERROR, 'UTF-8');
        $title = $entry->title.($live ? ' · Published' : ' · Draft');
        foreach ($doc->querySelectorAll('a') as $anchor) {
            if ($anchor->hasAttribute('data-page')) {
                if ($live && ($id = (int) $anchor->getAttribute('data-page')) && $id !== $entry->id) {
                    $this->incoming[$id] = true;
                }

                continue;
            }
            $this->link(trim($anchor->getAttribute('href') ?? ''), $entry, $title, 'admin.posts.editor', $live);
        }
        if ($this->publishedOnly) {
            return;
        }
        foreach ($doc->querySelectorAll('img') as $index => $img) {
            $alt = trim($img->getAttribute('alt') ?? '');
            // Empty gallery descriptions render as a numbered placeholder.
            if ($alt === '' || preg_match('/^Photo [0-9]+$/D', $alt)) {
                $number = $index + 1;
                $this->flag('Missing alt text', $entry->id, $title, "Photo {$number} needs a description.", 'Add alt text',
                    route('admin.posts.editor', $entry), $number.'|'.$img->getAttribute('src'));
            }
        }
    }

    private function link(string $url, ?Post $entry, string $title, string $route, bool $live = true, ?string $parameter = null): void
    {
        if ($url === '' || str_starts_with($url, '#') || preg_match('/^(mailto|tel):/i', $url)) {
            return;
        }
        $source = $entry?->id ?? $route;
        try {
            $base = new Uri(url($entry?->publicPath() ?? '/'));
            $target = UriResolver::resolve($base, new Uri($url))->withFragment('');
        } catch (InvalidArgumentException) {
            $target = null;
        }
        if ($target && $target->getHost() !== $base->getHost()) {
            if (! $live || ! in_array($target->getScheme(), ['http', 'https'], true) || strlen((string) $target) > 2048) {
                return;
            }
            $hash = hash('sha256', (string) $target);
            if ($this->publishedOnly) {
                $this->external[$hash] = (string) $target;
            }
            if (! isset($this->failed[$hash])) {
                return;
            }
            $this->flag('Unreachable link', $source, $title, $url.' · '.$this->failed[$hash].' days in a row',
                'Edit link', route($route, $parameter ?? $entry), $hash);

            return;
        }
        if ($this->publishedOnly) {
            return;
        }
        $path = rtrim(rawurldecode($target?->getPath() ?? ''), '/') ?: '/';
        if (! $target || ! isset($this->paths[$path])) {
            $this->flag('Broken link', $source, $title, $url, 'Edit link', route($route, $parameter ?? $entry));
        } elseif ($live && $this->paths[$path] && $this->paths[$path] !== $entry?->id) {
            $this->incoming[$this->paths[$path]] = true;
        }
    }

    /** @return array<string,int> Public addresses, aliases and assets. Zero indicates a built-in destination. */
    private function publicPaths(): array
    {
        $paths = array_fill_keys(['/', '/blog', '/contact', '/sitemap.xml'], 0);
        $categories = SiteSettings::categories();
        foreach (array_keys($categories) as $slug) {
            $paths['/'.$slug] = 0;
        }
        foreach (Post::query()->published()->get(['id', 'slug', 'page_path']) as $entry) {
            $paths[$entry->publicPath()] = $entry->id;
            if ($entry->isPage()) {
                // A page at a category's address still redirects from its own.
                $paths[$entry->page_path] = $entry->id;
            }
        }
        $paths += DB::table('page_addresses')->where('page_addresses.site_id', Site::currentId())->join('posts', 'posts.id', '=', 'page_addresses.post_id')->where('posts.site_id', Site::currentId())
            ->where('was_public', true)->whereNotNull('published_at')->pluck('post_id', 'path')->all();
        foreach (Upload::query()->get(['key', 'kind', 'widths', 'track']) as $upload) {
            if ($upload->kind === 'photo') {
                foreach ($upload->widths ?? [] as $width) {
                    $paths["/media/{$upload->key}/{$width}.webp"] = 0;
                }
            } elseif ($upload->kind === 'track') {
                foreach (array_filter($upload->track ?? []) as $version) {
                    $paths['/tracks/'.$version['key'].'.gpx'] = $paths['/tracks/'.$version['key'].'.json'] = 0;
                }
            } else {
                $paths['/files/'.$upload->key] = 0;
            }
        }

        return $paths;
    }

    private function flag(string $kind, string|int $source, string $title, string $detail, string $action, string $href, ?string $identity = null): void
    {
        $key = hash('sha256', $kind.'|'.$source.'|'.($identity ?? $detail));
        $this->issues[$key] ??= compact('kind', 'title', 'detail', 'action', 'href');
    }
}
