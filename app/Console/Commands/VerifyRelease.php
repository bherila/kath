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
            ! Schema::hasColumns('posts', ['draft_details', 'last_block_revision', 'draft_changed_at', 'cover', 'template_id', 'published_parts']) ||
            ! Schema::hasColumns('uploads', ['deleted_at', 'purged_at']) ||
            ! Schema::hasColumns('external_link_checks', ['url_hash', 'checked_at', 'failed_days']) ||
            ! Schema::hasColumn('ignored_health_issues', 'fingerprint') ||
            ! Schema::hasColumns('site_settings', ['settings', 'preview_key', 'revision']) ||
            ! Schema::hasColumns('site_menus', ['menus', 'revision']) ||
            ! Schema::hasColumns('layout_parts', ['site_id', 'draft', 'published', 'revision', 'deleted_at']) ||
            ! Schema::hasColumns('layout_part_versions', ['site_id', 'layout_part_id', 'nodes']) ||
            ! Schema::hasColumns('sites', ['primary_host', 'enabled', 'editors', 'language']) ||
            ! Schema::hasColumns('site_domains', ['host', 'site_id', 'verified_at']) ||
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

    private function checkSite(BlogController $blog): bool
    {
        if (! DB::table('site_settings')->where('site_id', Site::currentId())->exists() ||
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
