<?php

namespace App\Console\Commands;

use App\Http\Controllers\BlogController;
use App\Models\LayoutPart;
use App\Models\PageAddresses;
use App\Models\Site;
use Illuminate\Console\Command;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VerifyRelease extends Command
{
    protected $signature = 'release:verify';

    protected $description = 'Check migration history, page addresses and public rendering without publishing changes';

    public function handle(Migrator $migrator, BlogController $blog): int
    {
        $files = $migrator->getMigrationFiles(database_path('migrations'));
        if (! $files || ! $migrator->repositoryExists() || array_diff(array_keys($files), $migrator->getRepository()->getRan())) {
            $this->error('The migration ledger is incomplete.');

            return self::FAILURE;
        }

        if (! Schema::hasColumns('daily_page_views', ['day', 'subject', 'views', 'opted_in_views', 'browsers', 'registers']) ||
            ! Schema::hasColumns('daily_page_locations', ['daily_page_view_id', 'country', 'city', 'views']) ||
            ! Schema::hasColumns('posts', ['draft_details', 'last_block_revision', 'draft_changed_at', 'cover', 'seo', 'template_id', 'published_parts', 'collection_values']) ||
            ! Schema::hasColumns('uploads', ['deleted_at', 'purged_at']) ||
            ! Schema::hasColumns('external_link_checks', ['url_hash', 'checked_at', 'failed_days']) ||
            ! Schema::hasColumn('ignored_health_issues', 'fingerprint') ||
            ! Schema::hasColumns('site_settings', ['settings', 'preview_key', 'revision']) ||
            ! Schema::hasColumns('site_menus', ['menus', 'revision']) ||
            ! Schema::hasColumns('layout_parts', ['site_id', 'draft', 'published', 'revision', 'deleted_at']) ||
            ! Schema::hasColumns('layout_part_versions', ['site_id', 'layout_part_id', 'nodes']) ||
            ! Schema::hasColumns('sites', ['primary_host', 'enabled', 'editors', 'language']) ||
            ! Schema::hasColumns('site_domains', ['host', 'site_id', 'verified_at']) ||
            ! Schema::hasColumns('cms_mcp_changes', ['site_id', 'user_id', 'receipt', 'to_revision']) ||
            ! Schema::hasColumns('cms_collections', ['site_id', 'system_key', 'live', 'published_revision']) ||
            ! Schema::hasColumns('cms_items', ['site_id', 'collection_id', 'post_id', 'live']) ||
            ! Schema::hasColumns('cms_versions', ['site_id', 'snapshot', 'fields']) ||
            ! Schema::hasColumns('cms_references', ['site_id', 'field_id', 'source_id']) ||
            ! Schema::hasColumns('cms_designs', ['site_id', 'design', 'published']) ||
            ! Schema::hasColumns('cms_addresses', ['site_id', 'path', 'item_id']) ||
            ! Schema::hasColumns('cms_list_uses', ['site_id', 'collection_id', 'post_id']) ||
            ! Schema::hasColumns('published_media', ['site_id', 'asset', 'owner']) ||
            ! Schema::hasColumns('media_exports', ['site_id', 'asset', 'token']) ||
            ! Schema::hasColumn('post_versions', 'details')) {
            $this->error('The CMS schema or page address history is incomplete.');

            return self::FAILURE;
        }

        foreach (['posts', 'uploads', 'post_versions', 'page_addresses', 'published_page_links', 'site_settings', 'site_menus', 'daily_page_views', 'external_link_checks', 'ignored_health_issues'] as $table) {
            if (! Schema::hasColumn($table, 'site_id')) {
                $this->error('Site ownership is missing.');

                return self::FAILURE;
            }
        }
        if (! $this->validDelivery()) {
            $this->error('Check the media storage driver, delivery mode and origin.');

            return self::FAILURE;
        }
        $sites = Site::available()->get();
        if ($sites->isEmpty() || $sites->count() !== Site::where('enabled', true)->count()) {
            $this->error('Every enabled site needs a verified primary hostname.');

            return self::FAILURE;
        }
        foreach ($sites as $site) {
            if (! $site->run(fn () => $this->checkSite($blog))) {
                $this->error("Site {$site->id} is missing settings, address history or public pages.");

                return self::FAILURE;
            }
        }

        $this->info('Release verified.');

        return self::SUCCESS;
    }

    private function validDelivery(): bool
    {
        $storage = config('filesystems.media_storage');
        $mode = config('filesystems.media_delivery');
        if (! in_array($storage, ['local', 's3'], true) || ! in_array($mode, ['application', 'direct', 'redirect'], true)) {
            return false;
        }
        if ($storage === 's3' && (blank(config('filesystems.disks.uploads.bucket')) || blank(config('filesystems.disks.uploads.region')))) {
            return false;
        }
        if ($mode !== 'redirect') {
            return true;
        }
        $origin = config('filesystems.media_public_origin');
        if (blank($origin)) {
            return $storage === 's3';
        }

        return is_string($origin) && preg_match('~^https://[a-z0-9.-]+$~Di', $origin)
            && filter_var(parse_url($origin, PHP_URL_HOST), FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && ! DB::table('site_domains')->where('host', strtolower(parse_url($origin, PHP_URL_HOST)))->exists();
    }

    private function checkSite(BlogController $blog): bool
    {
        if (DB::table('cms_collections')->where('site_id', Site::currentId())->whereIn('system_key', ['trips', 'peaks'])->whereNotNull('live')->whereNull('archived_at')->count() !== 2 ||
            ! DB::table('site_settings')->where('site_id', Site::currentId())->exists() ||
            ! LayoutPart::where('code', 'default')->where('kind', 'template')->whereNotNull('published')->exists() ||
            ! DB::table('site_menus')->where('site_id', Site::currentId())->exists() || ! $this->addressesMatch()) {
            return false;
        }
        // Exercise the real controllers, templates, database reads and asset manifest
        // without opening a public maintenance exception or printing rendered content.
        $home = $blog->home(Request::create('/'))->render();
        $index = $blog->index()->render();
        $sitemap = $blog->sitemap();

        return str_contains($home, '<main') && str_contains($index, '<main') &&
            $sitemap->isOk() && str_contains($sitemap->getContent(), '<urlset');
    }

    private function addressesMatch(): bool
    {
        $missing = DB::table('posts as p')->where('p.site_id', Site::currentId())
            ->leftJoin('page_addresses as a', function ($join): void {
                $join->on('a.post_id', '=', 'p.id')->on('a.path', '=', 'p.page_path');
            })
            ->where('p.page_path', '!=', '/')
            ->where(fn ($query) => $query->whereNull('a.path')
                ->orWhere(fn ($live) => $live->whereNotNull('p.published_at')->where('a.was_public', false)))
            ->exists();
        if ($missing) {
            return false;
        }

        // Exercise the actual resolver once, regardless of the number of aliases.
        $alias = DB::table('page_addresses as a')->where('a.site_id', Site::currentId())->join('posts as p', 'p.id', '=', 'a.post_id')
            ->where('a.was_public', true)->whereNotNull('p.published_at')
            ->whereColumn('a.path', '!=', 'p.page_path')->first(['a.path', 'p.page_path']);

        return ! $alias || PageAddresses::destination($alias->path) === $alias->page_path;
    }
}
